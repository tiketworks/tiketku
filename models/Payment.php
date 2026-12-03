<?php
class Payment {
    private $conn;
    private $table_name = "payments";

    public $id;
    public $amount;
    public $method;
    public $status;
    public $ticket_id;
    public $ticket_code;
    public $payment_date;
    public $proof_path;
    public $proof_uploaded_at;
    public $reject_reason;
    public $user_id;
    public $organizer_id;
    public $ticket_status;

    public function __construct($db) {
        $this->conn = $db;
    }

    /**
     * All payments. When $organizerId is given, only payments of events of that organization
     * (used for organizers; admin passes null and sees everything).
     */
    public function readAll($organizerId = null) {
        $query = "SELECT p.*, t.ticket_code, t.qty, t.status as ticket_status,
                        u.name as user_name, e.name as event_name, e.organizer_id
                FROM " . $this->table_name . " p
                LEFT JOIN tickets t  ON p.ticket_id = t.id
                LEFT JOIN users u    ON t.user_id = u.id
                LEFT JOIN events e   ON t.event_id = e.id";
        if ($organizerId !== null) {
            $query .= " WHERE e.organizer_id = :oid";
        }
        $query .= " ORDER BY p.payment_date DESC";

        $stmt = $this->conn->prepare($query);
        if ($organizerId !== null) {
            $stmt->bindValue(':oid', (int) $organizerId, PDO::PARAM_INT);
        }
        $stmt->execute();
        return $stmt;
    }

    public function create() {
        $query = "INSERT INTO " . $this->table_name . "
                  SET amount=:amount, method=:method, ticket_id=:ticket_id, status='unpaid'";
        $stmt  = $this->conn->prepare($query);

        $this->amount    = htmlspecialchars(strip_tags($this->amount));
        $this->method    = htmlspecialchars(strip_tags($this->method));
        $this->ticket_id = htmlspecialchars(strip_tags($this->ticket_id));

        $stmt->bindParam(":amount",    $this->amount);
        $stmt->bindParam(":method",    $this->method);
        $stmt->bindParam(":ticket_id", $this->ticket_id);

        return $stmt->execute();
    }

    private function selectWithOrder() {
        return "SELECT p.*, t.ticket_code, t.user_id, t.qty, t.status AS ticket_status, e.organizer_id
                FROM " . $this->table_name . " p
                LEFT JOIN tickets t ON p.ticket_id = t.id
                LEFT JOIN events e  ON t.event_id = e.id";
    }

    private function fill($row) {
        $this->id                = $row['id'];
        $this->amount            = $row['amount'];
        $this->method            = $row['method'];
        $this->status            = $row['status'];
        $this->ticket_id         = $row['ticket_id'];
        $this->ticket_code       = $row['ticket_code'];
        $this->user_id           = $row['user_id'];
        $this->organizer_id      = $row['organizer_id'];
        $this->ticket_status     = $row['ticket_status'];
        $this->proof_path        = $row['proof_path'] ?? null;
        $this->proof_uploaded_at = $row['proof_uploaded_at'] ?? null;
        $this->reject_reason     = $row['reject_reason'] ?? null;
    }

    public function readOne() {
        $stmt = $this->conn->prepare($this->selectWithOrder() . " WHERE p.id = ? LIMIT 0,1");
        $stmt->bindValue(1, (int) $this->id, PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row) {
            $this->fill($row);
            return true;
        }
        return false;
    }

    /** Latest payment of an order as an array, or false. */
    public function findByTicket($ticketId) {
        $stmt = $this->conn->prepare($this->selectWithOrder() . " WHERE p.ticket_id = ? ORDER BY p.id DESC LIMIT 0,1");
        $stmt->bindValue(1, (int) $ticketId, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function updateStatus() {
        $query = "UPDATE " . $this->table_name . " SET status = :status WHERE id = :id";
        $stmt  = $this->conn->prepare($query);
        $this->status = htmlspecialchars(strip_tags($this->status));
        $this->id     = htmlspecialchars(strip_tags($this->id));
        $stmt->bindParam(':status', $this->status);
        $stmt->bindParam(':id',     $this->id);
        return $stmt->execute();
    }

    /** Student uploaded a proof: status becomes "submitted" and any old reject reason is cleared. */
    public function saveProof($fileName) {
        $stmt = $this->conn->prepare(
            "UPDATE " . $this->table_name . "
             SET proof_path = :path, proof_uploaded_at = NOW(), status = 'submitted', reject_reason = NULL
             WHERE id = :id"
        );
        $stmt->bindValue(':path', $fileName);
        $stmt->bindValue(':id', (int) $this->id, PDO::PARAM_INT);
        return $stmt->execute();
    }

    public function markPaid() {
        $stmt = $this->conn->prepare("UPDATE " . $this->table_name . " SET status = 'paid', reject_reason = NULL WHERE id = :id");
        $stmt->bindValue(':id', (int) $this->id, PDO::PARAM_INT);
        return $stmt->execute();
    }

    public function markRejected($reason) {
        $stmt = $this->conn->prepare("UPDATE " . $this->table_name . " SET status = 'rejected', reject_reason = :reason WHERE id = :id");
        $stmt->bindValue(':reason', $reason);
        $stmt->bindValue(':id', (int) $this->id, PDO::PARAM_INT);
        return $stmt->execute();
    }

    public function markFailed() {
        $stmt = $this->conn->prepare("UPDATE " . $this->table_name . " SET status = 'failed' WHERE id = :id");
        $stmt->bindValue(':id', (int) $this->id, PDO::PARAM_INT);
        return $stmt->execute();
    }
}
?>
