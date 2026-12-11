<?php
require_once __DIR__ . '/../models/Payment.php';
require_once __DIR__ . '/../models/Ticket.php';
require_once __DIR__ . '/../helpers/Mailer.php';

/**
 * Payment review (US-09). Admin sees every payment; an organizer only the payments of
 * events of their own organization. All state changes are POST requests.
 */
class PaymentController {
    private $db;
    private $payment;
    private $ticket;

    public function __construct($db) {
        $this->db      = $db;
        $this->payment = new Payment($db);
        $this->ticket  = new Ticket($db);
    }

    private function requireManager() {
        if (!Auth::isEventManager()) {
            Auth::redirect('controller=event&action=index&error=forbidden');
        }
    }

    private function requirePost() {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            Auth::redirect('controller=payment&action=index');
        }
    }

    /** Loads the payment from ?id= and makes sure the current user may handle it. */
    private function loadManagedPayment() {
        $this->payment->id = (int) ($_GET['id'] ?? 0);
        if (!$this->payment->id || !$this->payment->readOne()
            || !Auth::canManageEvent($this->payment->organizer_id)) {
            Auth::redirect('controller=payment&action=index&error=forbidden');
        }
    }

    /** A proof waiting for review (or a cash order paid at the desk) can be confirmed or rejected. */
    private function canReview() {
        return $this->payment->ticket_status === 'pending'
            && ($this->payment->status === 'submitted'
                || ($this->payment->status === 'unpaid' && $this->payment->method === 'cash'));
    }

    public function index() {
        $this->requireManager();
        $this->ticket->expirePending();
        $organizerId = Auth::isAdmin() ? null : Auth::organizerId();
        $stmt     = $this->payment->readAll($organizerId);
        $payments = $stmt->fetchAll(PDO::FETCH_ASSOC);
        require_once __DIR__ . '/../views/payments/index.php';
    }

    public function confirm() {
        $this->requireManager();
        $this->requirePost();
        $this->loadManagedPayment();
        if (!$this->canReview()) {
            Auth::redirect('controller=payment&action=index&error=not_reviewable');
        }

        try {
            $this->db->beginTransaction();
            $this->payment->markPaid();
            $this->ticket->id     = $this->payment->ticket_id;
            $this->ticket->status = 'confirmed';
            $this->ticket->updateStatus();
            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            Auth::redirect('controller=payment&action=index&error=save_failed');
        }
        // US-14: tell the student. Best effort: a mail problem never undoes the confirmation.
        Mailer::sendTicketConfirmed($this->db, $this->payment->ticket_id);
        Auth::redirect('controller=payment&action=index&success=confirmed');
    }

    public function reject() {
        $this->requireManager();
        $this->requirePost();
        $this->loadManagedPayment();
        if (!$this->canReview()) {
            Auth::redirect('controller=payment&action=index&error=not_reviewable');
        }

        $reason = trim($_POST['reason'] ?? '');
        if ($reason === '') {
            Auth::redirect('controller=payment&action=index&error=reason_required');
        }
        $reason = mb_substr($reason, 0, 255);

        try {
            $this->db->beginTransaction();
            $this->payment->markRejected($reason);
            // The order stays pending so the student can upload a new proof within 24 hours.
            $this->ticket->renewExpiry($this->payment->ticket_id);
            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            Auth::redirect('controller=payment&action=index&error=save_failed');
        }
        Auth::redirect('controller=payment&action=index&success=rejected');
    }

    /** Cancel an unpaid (or rejected) pending order; its quota is released. */
    public function cancel() {
        $this->requireManager();
        $this->requirePost();
        $this->loadManagedPayment();
        if ($this->payment->ticket_status !== 'pending'
            || !in_array($this->payment->status, ['unpaid', 'rejected'], true)) {
            Auth::redirect('controller=payment&action=index&error=not_reviewable');
        }

        try {
            $this->db->beginTransaction();
            $this->payment->markFailed();
            $this->ticket->id     = $this->payment->ticket_id;
            $this->ticket->status = 'cancelled';
            $this->ticket->updateStatus();
            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            Auth::redirect('controller=payment&action=index&error=save_failed');
        }
        Auth::redirect('controller=payment&action=index&success=cancelled');
    }

    /** Shows an uploaded proof to its owner or to the organizer/admin who manages the event. */
    public function proof() {
        if (!Auth::isLoggedIn()) {
            Auth::redirect('controller=auth&action=login');
        }
        $this->payment->id = (int) ($_GET['id'] ?? 0);
        if (!$this->payment->id || !$this->payment->readOne() || empty($this->payment->proof_path)) {
            http_response_code(404);
            echo 'Proof not found.';
            exit;
        }

        $isOwner   = (int) $this->payment->user_id === (int) $_SESSION['user_id'];
        $isManager = Auth::canManageEvent($this->payment->organizer_id);
        if (!$isOwner && !$isManager) {
            http_response_code(403);
            echo 'You do not have permission to do that.';
            exit;
        }

        $file = __DIR__ . '/../public/uploads/proofs/' . basename($this->payment->proof_path);
        if (!is_file($file)) {
            http_response_code(404);
            echo 'Proof not found.';
            exit;
        }

        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file);
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . filesize($file));
        header('X-Content-Type-Options: nosniff');
        header('Content-Disposition: inline; filename="proof-' . (int) $this->payment->id . '.' . pathinfo($file, PATHINFO_EXTENSION) . '"');
        readfile($file);
        exit;
    }
}
?>
