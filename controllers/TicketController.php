<?php
require_once __DIR__ . '/../models/Ticket.php';
require_once __DIR__ . '/../models/Event.php';
require_once __DIR__ . '/../models/Payment.php';
require_once __DIR__ . '/../models/User.php';
require_once __DIR__ . '/../models/TicketCategory.php';
require_once __DIR__ . '/../helpers/Mailer.php';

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
        $ticket  = $this->ticket;
        $payment = $this->payment->findByTicket($ticket->id);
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

            // US-16: only approved events can be bought.
            if ($this->event->approval_status !== 'approved') {
                $this->renderCreate('This event is not open for ticket sales.', null);
                return;
            }

            // Sales close when the event starts.
            if (Event::hasStarted($this->event->event_date)) {
                $this->renderCreate('Ticket sales for this event are closed.', null);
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

            // US-17: a second active order for the same event needs an explicit confirmation.
            $this->ticket->expirePending();
            $confirmedDuplicate = ($_POST['confirm_duplicate'] ?? '') === '1';
            if (!$confirmedDuplicate
                && $this->ticket->activeCountForUser($_SESSION['user_id'], $event_id) > 0) {
                $this->renderCreate(null, $event_id, true);
                return;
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

                // A free order (total Rp 0) needs no payment: confirm it right away.
                if ($this->payment->amount <= 0) {
                    $this->payment->id = $this->db->lastInsertId();
                    $this->payment->markPaid();
                    $this->ticket->id     = $ticket_id;
                    $this->ticket->status = 'confirmed';
                    $this->ticket->updateStatus();
                    $this->ticket->clearExpiry($ticket_id);
                    $freeConfirmed = true;
                }

                $this->db->commit();
            } catch (Throwable $e) {
                if ($this->db->inTransaction()) {
                    $this->db->rollBack();
                }
                $this->renderCreate('The order could not be saved. Please try again.', $event_id);
                return;
            }

            // US-14: a free order is confirmed straight away, so the student gets the email now.
            if (!empty($freeConfirmed)) {
                Mailer::sendTicketConfirmed($this->db, $ticket_id);
            }

            header("Location: /event_ticketing/public/index.php?controller=ticket&action=detail&id=" . $ticket_id);
            exit;
        }

        $this->ticket->expirePending();
        $this->renderCreate(null, $_GET['event_id'] ?? null);
    }

    /** Loads everything the order form needs and shows it. */
    private function renderCreate($error = null, $event_id = null, $duplicateWarning = false) {
        $evStmt = $this->event->readAll('', null, true);   // approved events only (US-16)
        $events = $evStmt->fetchAll(PDO::FETCH_ASSOC);

        // Hide events that have already started (sales are closed).
        $events = array_values(array_filter($events, function ($ev) {
            return !Event::hasStarted($ev['event_date']);
        }));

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

        // US-17: how many active orders this student already has per event.
        $activeByEvent = [];
        foreach ($events as $ev) {
            $n = $this->ticket->activeCountForUser($_SESSION['user_id'], $ev['id']);
            if ($n > 0) {
                $activeByEvent[(int) $ev['id']] = $n;
            }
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

    /** Student uploads a transfer/QRIS proof for an own pending order (US-15). */
    public function uploadProof() {
        if (!Auth::isLoggedIn()) {
            Auth::redirect('controller=auth&action=login');
        }
        $id   = (int) ($_GET['id'] ?? 0);
        $back = function ($query) use ($id) {
            Auth::redirect('controller=ticket&action=detail&id=' . $id . '&' . $query);
        };
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $back('');
        }

        $this->ticket->id = $id;
        if (!$id || !$this->ticket->readOne() || (int) $this->ticket->user_id !== (int) $_SESSION['user_id']) {
            Auth::redirect('controller=ticket&action=index&error=forbidden');
        }

        $pay = $this->payment->findByTicket($id);
        if (!$pay || $this->ticket->status !== 'pending'
            || !in_array($pay['status'], ['unpaid', 'rejected'], true)) {
            $back('error=proof_not_allowed');
        }

        $f = $_FILES['proof'] ?? null;
        if (!$f || $f['error'] === UPLOAD_ERR_NO_FILE) {
            $back('error=proof_missing');
        }
        if ($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE || $f['size'] > 2 * 1024 * 1024) {
            $back('error=proof_too_large');
        }
        if ($f['error'] !== UPLOAD_ERR_OK) {
            $back('error=proof_invalid');
        }

        // Check the real file type, not the name the browser sent.
        $mime    = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
        $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'application/pdf' => 'pdf'];
        if (!isset($allowed[$mime])) {
            $back('error=proof_invalid');
        }

        $dir = __DIR__ . '/../public/uploads/proofs';
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        $name = 'proof_' . (int) $pay['id'] . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $allowed[$mime];
        if (!move_uploaded_file($f['tmp_name'], $dir . '/' . $name)) {
            $back('error=proof_save_failed');
        }

        try {
            $this->db->beginTransaction();
            $this->payment->id = (int) $pay['id'];
            $this->payment->saveProof($name);
            // The order is now waiting for the organizer, so it must not expire meanwhile.
            $this->ticket->clearExpiry($id);
            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            @unlink($dir . '/' . $name);
            $back('error=proof_save_failed');
        }

        if (!empty($pay['proof_path'])) {
            @unlink($dir . '/' . basename($pay['proof_path']));
        }
        $back('success=proof_uploaded');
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
                // Keep the payment in step with the order (same as the organizer cancel and the 24h expiry).
                $this->db->prepare("UPDATE payments SET status = 'failed'
                                    WHERE ticket_id = ? AND status IN ('unpaid', 'submitted', 'rejected')")
                         ->execute([(int) $this->ticket->id]);
            }
            header("Location: /event_ticketing/public/index.php?controller=ticket&action=index&success=cancelled");
            exit;
        }
    }
}
?>