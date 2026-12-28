<?php
class Ticket {
    private $conn;
    private $table_name = "tickets";

    public $id;
    public $ticket_code;
    public $status;
    public $qty;
    public $event_id;
    public $user_id;
    public $event_name;
    public $user_name;
    public $event_date;
    public $venue;
    public $price;
    public $organizer_name;
    public $purchase_date;
    public $category_id;
    public $category_name;
    public $expires_at;
    public $unit_price;

    public function __construct($db) {
        $this->conn = $db;
    }

    public function readAll() {
        $query = "SELECT t.*, e.name as event_name, e.event_date, e.venue, e.price,
                         o.name as organizer_name, u.name as user_name,
                         c.name as category_name, c.price as category_price
                  FROM " . $this->table_name . " t
                  LEFT JOIN events e     ON t.event_id = e.id
                  LEFT JOIN organizers o ON e.organizer_id = o.id
                  LEFT JOIN users u      ON t.user_id = u.id
                  LEFT JOIN ticket_categories c ON t.category_id = c.id
                  ORDER BY t.purchase_date DESC";
        $stmt = $this->conn->prepare($query);
        $stmt->execute();
        return $stmt;
    }

    public function readByUser($user_id) {
        $query = "SELECT t.*, e.name as event_name, e.event_date, e.venue, e.price,
                         o.name as organizer_name, u.name as user_name,
                         c.name as category_name, c.price as category_price
                  FROM " . $this->table_name . " t
                  LEFT JOIN events e     ON t.event_id = e.id
                  LEFT JOIN organizers o ON e.organizer_id = o.id
                  LEFT JOIN users u      ON t.user_id = u.id
                  LEFT JOIN ticket_categories c ON t.category_id = c.id
                  WHERE t.user_id = ?
                  ORDER BY t.purchase_date DESC";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(1, $user_id);
        $stmt->execute();
        return $stmt;
    }

    public function create($custom_prefix = null, $qty = 1) {
        $uniquePart = strtoupper(substr(uniqid(), -4));
        $date       = date('Ymd');
        $prefix     = 'TIX';

        if (!empty($custom_prefix)) {
            $clean = strtoupper(preg_replace('/[^A-Z0-9]/i', '', $custom_prefix));
            if (!empty($clean)) $prefix = substr($clean, 0, 6);
        }

        $this->ticket_code = $prefix . '-' . $date . '-' . $uniquePart;
        $this->qty         = max(1, (int)$qty);

        $query = "INSERT INTO " . $this->table_name . "
                  SET ticket_code=:ticket_code, event_id=:event_id,
                      user_id=:user_id, qty=:qty, status='pending',
                      category_id=:category_id,
                      expires_at=DATE_ADD(NOW(), INTERVAL 24 HOUR)";
        $stmt = $this->conn->prepare($query);

        $this->ticket_code = htmlspecialchars(strip_tags($this->ticket_code));
        $this->event_id    = htmlspecialchars(strip_tags($this->event_id));
        $this->user_id     = htmlspecialchars(strip_tags($this->user_id));

        $stmt->bindParam(":ticket_code", $this->ticket_code);
        $stmt->bindParam(":event_id",    $this->event_id);
        $stmt->bindParam(":user_id",     $this->user_id);
        $stmt->bindParam(":qty",         $this->qty);
        $stmt->bindValue(":category_id", $this->category_id ?: null, $this->category_id ? PDO::PARAM_INT : PDO::PARAM_NULL);

        if ($stmt->execute()) {
            return $this->conn->lastInsertId();
        }
        return false;
    }

    public function readOne() {
        $query = "SELECT t.*, e.name as event_name, e.event_date, e.venue, e.price,
                         o.name as organizer_name, u.name as user_name,
                         c.name as category_name, c.price as category_price
                  FROM " . $this->table_name . " t
                  LEFT JOIN events e     ON t.event_id = e.id
                  LEFT JOIN organizers o ON e.organizer_id = o.id
                  LEFT JOIN users u      ON t.user_id = u.id
                  LEFT JOIN ticket_categories c ON t.category_id = c.id
                  WHERE t.id = ? LIMIT 0,1";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(1, $this->id);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row) {
            $this->ticket_code    = $row['ticket_code'];
            $this->status         = $row['status'];
            $this->qty            = $row['qty'] ?? 1;
            $this->event_id       = $row['event_id'];
            $this->user_id        = $row['user_id'];
            $this->event_name     = $row['event_name'];
            $this->user_name      = $row['user_name'];
            $this->event_date     = $row['event_date'];
            $this->venue          = $row['venue'];
            $this->price          = $row['price'];
            $this->organizer_name = $row['organizer_name'];
            $this->purchase_date  = $row['purchase_date'];
            $this->category_id    = $row['category_id'] ?? null;
            $this->category_name  = $row['category_name'] ?? null;
            $this->expires_at     = $row['expires_at'] ?? null;
            $this->unit_price     = $row['category_price'] ?? $row['price'];
            return true;
        }
        return false;
    }

    /**
     * Cancel pending orders whose 24 hours are over and mark their payment as failed.
     * Cancelled orders no longer count against any quota. Returns the number of orders cancelled.
     */
    public function expirePending() {
        $this->conn->prepare(
            "UPDATE payments p JOIN tickets t ON p.ticket_id = t.id
             SET p.status = 'failed'
             WHERE t.status = 'pending' AND t.expires_at IS NOT NULL AND t.expires_at < NOW()
               AND p.status IN ('unpaid','rejected')"
        )->execute();

        $stmt = $this->conn->prepare(
            "UPDATE " . $this->table_name . " SET status = 'cancelled'
             WHERE status = 'pending' AND expires_at IS NOT NULL AND expires_at < NOW()"
        );
        $stmt->execute();
        return $stmt->rowCount();
    }

    /**
     * US-17: how many active orders (confirmed, or pending and not expired) this student
     * already has for this event.
     */
    public function activeCountForUser($userId, $eventId) {
        $stmt = $this->conn->prepare(
            "SELECT COUNT(*) FROM " . $this->table_name . "
             WHERE user_id = :uid AND event_id = :eid
               AND (status = 'confirmed'
                    OR (status = 'pending' AND (expires_at IS NULL OR expires_at >= NOW())))");
        $stmt->bindValue(':uid', (int) $userId, PDO::PARAM_INT);
        $stmt->bindValue(':eid', (int) $eventId, PDO::PARAM_INT);
        $stmt->execute();
        return (int) $stmt->fetchColumn();
    }

    /**
     * The text of a QR code is "CODE|Event|Name" (see the e-ticket). Only the code matters here,
     * so a scanner may also send the plain code.
     */
    public static function codeFromScan($text) {
        $parts = explode('|', (string) $text, 2);
        return trim($parts[0]);
    }

    /**
     * US-12: check a ticket in at the entrance of one event.
     * Returns ['result' => ok | already_used | not_found | wrong_event | not_confirmed, 'ticket' => row|null].
     * The final UPDATE only succeeds while checked_in_at is still NULL, so two scans at the same
     * moment can never both pass.
     */
    public function checkIn($scannedText, $eventId) {
        $code = self::codeFromScan($scannedText);
        if ($code === '') {
            return ['result' => 'not_found', 'ticket' => null];
        }
        $stmt = $this->conn->prepare(
            "SELECT t.id, t.ticket_code, t.status, t.qty, t.event_id, t.checked_in_at,
                    u.name AS user_name, c.name AS category_name
             FROM " . $this->table_name . " t
             LEFT JOIN users u ON t.user_id = u.id
             LEFT JOIN ticket_categories c ON t.category_id = c.id
             WHERE t.ticket_code = :code LIMIT 1");
        $stmt->bindValue(':code', $code);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            return ['result' => 'not_found', 'ticket' => null];
        }
        if ((int) $row['event_id'] !== (int) $eventId) {
            return ['result' => 'wrong_event', 'ticket' => $row];
        }
        if ($row['status'] !== 'confirmed') {
            return ['result' => 'not_confirmed', 'ticket' => $row];
        }
        if ($row['checked_in_at'] !== null) {
            return ['result' => 'already_used', 'ticket' => $row];
        }

        $upd = $this->conn->prepare(
            "UPDATE " . $this->table_name . " SET checked_in_at = NOW()
             WHERE id = :id AND status = 'confirmed' AND checked_in_at IS NULL");
        $upd->bindValue(':id', (int) $row['id'], PDO::PARAM_INT);
        $upd->execute();
        if ($upd->rowCount() !== 1) {
            return ['result' => 'already_used', 'ticket' => $row];
        }
        $row['checked_in_at'] = date('Y-m-d H:i:s');
        return ['result' => 'ok', 'ticket' => $row];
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

    /** Order has a proof waiting for review: it must not expire while the organizer checks it. */
    public function clearExpiry($id) {
        $stmt = $this->conn->prepare("UPDATE " . $this->table_name . " SET expires_at = NULL WHERE id = :id");
        $stmt->bindValue(':id', (int) $id, PDO::PARAM_INT);
        return $stmt->execute();
    }

    /** Proof rejected: give the student a fresh 24 hours to upload a new one. */
    public function renewExpiry($id) {
        $stmt = $this->conn->prepare("UPDATE " . $this->table_name . " SET expires_at = DATE_ADD(NOW(), INTERVAL 24 HOUR) WHERE id = :id");
        $stmt->bindValue(':id', (int) $id, PDO::PARAM_INT);
        return $stmt->execute();
    }

    public function delete() {
        $query = "DELETE FROM " . $this->table_name . " WHERE id = ?";
        $stmt  = $this->conn->prepare($query);
        $this->id = htmlspecialchars(strip_tags($this->id));
        $stmt->bindParam(1, $this->id);
        return $stmt->execute();
    }
}
?>