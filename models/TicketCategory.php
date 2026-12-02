<?php
class TicketCategory {
    private $conn;
    private $table_name = "ticket_categories";

    public function __construct($db) {
        $this->conn = $db;
    }

    public function readByEvent($event_id) {
        $query = "SELECT * FROM " . $this->table_name . " WHERE event_id = ? ORDER BY price ASC";
        $stmt  = $this->conn->prepare($query);
        $stmt->bindParam(1, $event_id);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Quantity currently held in a category: confirmed tickets plus pending tickets
     * that have not expired yet. Cancelled and expired orders do not count.
     */
    public function heldQty($category_id) {
        $query = "SELECT COALESCE(SUM(qty), 0) AS held FROM tickets
                  WHERE category_id = ?
                    AND (status = 'confirmed'
                         OR (status = 'pending' AND (expires_at IS NULL OR expires_at >= NOW())))";
        $stmt = $this->conn->prepare($query);
        $stmt->bindValue(1, (int) $category_id, PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return (int) $row['held'];
    }

    /** Remaining quota of one category row. Never below 0. */
    public function availableFor(array $category) {
        $remaining = (int) $category['quota'] - (int) $category['sold'] - $this->heldQty($category['id']);
        return max(0, $remaining);
    }

    /** Categories of an event, each with an 'available' number. */
    public function readByEventWithAvailability($event_id) {
        $categories = $this->readByEvent($event_id);
        foreach ($categories as $i => $c) {
            $categories[$i]['available'] = $this->availableFor($c);
        }
        return $categories;
    }

    /**
     * Lock one category row until the surrounding transaction ends, so two buyers
     * cannot take the last tickets at the same time. Returns the row or false.
     */
    public function lockForUpdate($category_id) {
        $query = "SELECT * FROM " . $this->table_name . " WHERE id = ? FOR UPDATE";
        $stmt  = $this->conn->prepare($query);
        $stmt->bindValue(1, (int) $category_id, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }
}
?>