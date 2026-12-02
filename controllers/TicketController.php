<?php
require_once __DIR__ . '/../models/Ticket.php';
require_once __DIR__ . '/../models/Event.php';
require_once __DIR__ . '/../models/Payment.php';
require_once __DIR__ . '/../models/User.php';
require_once __DIR__ . '/../models/TicketCategory.php';

class TicketController {
    private $db;
    private $ticket;
    private $event;
    private $payment;
    private $category;

    public function __construct($db) {
        $this->db      = $db;
        $this->ticket  = new Ticket($db);
        $this->event   = new Event($db);
        $this->payment = new Payment($db);
        $this->category = new TicketCategory($db);
    }

    public function index() {
        if (!isset($_SESSION['user_id'])) {
            header("Location: /event_ticketing/public/index.php?controller=auth&action=login");
            exit;
        }
        $this->ticket->expirePending();
        $stmt    = $this->ticket->readByUser($_SESSION['user_id']);
        $tickets = $stmt->fetchAll(PDO::FETCH_ASSOC);
        require_once __DIR__ . '/../views/tickets/index.php';
    }

    public function detail() {
        if (!isset($_SESSION['user_id'])) {
            header("Location: /event_ticketing/public/index.php?controller=auth&action=login");
            exit;
        }
        if (!isset($_GET['id'])) {
            header("Location: /event_ticketing/public/index.php?controller=ticket&action=index");
            exit;
        }
        $this->ticket->expirePending();
        $this->ticket->id = $_GET['id'];
        if (!$this->ticket->readOne()) {
            header("Location: /event_ticketing/public/index.php?controller=ticket&action=index");
            exit;
        }
        if ($this->ticket->user_id != $_SESSION['user_id'] && !$_SESSION['is_admin']) {
            header("Location: /event_ticketing/public/index.php?controller=ticket&action=index");
            exit;
        }
        $ticket = $this->ticket;
        require_once __DIR__ . '/../views/tickets/detail.php';
    }

    public function create() {
        if (!isset($_SESSION['user_id'])) {
            header("Location: /event_ticketing/public/index.php?controller=auth&action=login");
            exit;
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $event_id    = (int) ($_POST['event_id'] ?? 0);
            $category_id = (int) ($_POST['category_id'] ?? 0);
            $qty         = max(1, min(10, (int) ($_POST['qty'] ?? 1)));
            $method      = $_POST['payment_method'] ?? 'transfer';
            if (!in_array($method, ['transfer', 'cash', 'card'], true)) {
                $method = 'transfer';
            }
            $custom_prefix = $_POST['custom_prefix'] ?? null;

            $this->event->id = $event_id;
            if (!$event_id || !$this->event->readOne()) {
                $this->renderCreate('Please choose an event.', $event_id);
                return;
            }

            // An event with categories needs a valid category of that same event.
            $eventCategories = $this->category->readByEvent($event_id);
            $category = null;
            if (!empty($eventCategories)) {
                foreach ($eventCategories as $c) {
                    if ((int) $c['id'] === $category_id) {
                        $category = $c;
                    }
                }
                if ($category === null) {
                    $this->renderCreate('Please choose a ticket category.', $event_id);
                    return;
                }
            }

            // Check quota and create the order in one transaction. The category row is locked,
            // so two buyers cannot take the last tickets at the same time (quota never below 0).
            try {
                $this->db->beginTransaction();

                $this->ticket->expirePending();

                if ($category !== null) {
                    $locked = $this->category->lockForUpdate($category['id']);
                    $available = $this->category->availableFor($locked);
                    if ($qty > $available) {
                        $this->db->rollBack();
                        $msg = $available > 0
                            ? "Only $available ticket(s) left in this category."
                            : "This category is sold out.";
                        $this->renderCreate($msg, $event_id);
                        return;
                    }
                }

                // Total capacity of the event (pending orders count as well).
                if (($this->event->getConfirmedTicketsCount() + $qty) > $this->event->capacity) {
                    $this->db->rollBack();
                    $this->renderCreate("There isn't enough remaining capacity for $qty tickets.", $event_id);
                    return;
                }

                $this->ticket->event_id    = $event_id;
                $this->ticket->category_id = $category ? (int) $category['id'] : null;
                $this->ticket->user_id     = $_SESSION['user_id'];
                $ticket_id = $this->ticket->create($custom_prefix, $qty);
                if (!$ticket_id) {
                    throw new RuntimeException('Ticket was not created.');
                }

                $unitPrice = $category ? (float) $category['price'] : (float) $this->event->price;
                $this->payment->amount    = $unitPrice * $qty;
                $this->payment->method    = $method;
                $this->payment->ticket_id = $ticket_id;
                if (!$this->payment->create()) {
                    throw new RuntimeException('Payment was not created.');
                }

                $this->db->commit();
            } catch (Throwable $e) {
                if ($this->db->inTransaction()) {
                    $this->db->rollBack();
                }
                $this->renderCreate('The order could not be saved. Please try again.', $event_id);
                return;
            }

            header("Location: /event_ticketing/public/index.php?controller=ticket&action=detail&id=" . $ticket_id);
            exit;
        }

        $this->ticket->expirePending();
        $this->renderCreate(null, $_GET['event_id'] ?? null);
    }

    /** Loads everything the order form needs and shows it. */
    private function renderCreate($error = null, $event_id = null) {
        $evStmt = $this->event->readAll();
        $events = $evStmt->fetchAll(PDO::FETCH_ASSOC);

        // Categories with remaining quota per event, for the category dropdown.
        $categoriesByEvent = [];
        foreach ($events as $ev) {
            $list = [];
            foreach ($this->category->readByEventWithAvailability($ev['id']) as $c) {
                $list[] = [
                    'id'        => (int) $c['id'],
                    'name'      => $c['name'],
                    'price'     => (float) $c['price'],
                    'available' => (int) $c['available'],
                ];
            }
            $categoriesByEvent[$ev['id']] = $list;
        }

        $maxQty = 10;
        if ($event_id) {
            $this->event->id = $event_id;
            if ($this->event->readOne()) {
                $sisa   = $this->event->capacity - $this->event->getConfirmedTicketsCount();
                $maxQty = max(0, min(10, $sisa));
            }
        }

        require __DIR__ . '/../views/tickets/create.php';
    }

    public function cancel() {
        if (!isset($_SESSION['user_id'])) {
            header("Location: /event_ticketing/public/index.php?controller=auth&action=login");
            exit;
        }
        if (isset($_GET['id'])) {
            $this->ticket->id = $_GET['id'];
            $this->ticket->readOne();
            if ($this->ticket->user_id == $_SESSION['user_id']) {
                $this->ticket->status = 'cancelled';
                $this->ticket->updateStatus();
            }
            header("Location: /event_ticketing/public/index.php?controller=ticket&action=index&success=cancelled");
            exit;
        }
    }
}
?>