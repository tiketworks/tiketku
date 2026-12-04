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

    /** True when any order (of any status) was made in this category. */
    public function hasOrders($category_id) {
        $stmt = $this->conn->prepare("SELECT COUNT(*) FROM tickets WHERE category_id = ?");
        $stmt->bindValue(1, (int) $category_id, PDO::PARAM_INT);
        $stmt->execute();
        return (int) $stmt->fetchColumn() > 0;
    }

    /**
     * Cleans the category rows of the event form (cat_id[], cat_name[], cat_price[], cat_quota[]).
     * Completely empty rows are skipped. Returns [rows, error]; error is a message or null.
     */
    public static function parseForm(array $post) {
        $ids    = $post['cat_id']    ?? [];
        $names  = $post['cat_name']  ?? [];
        $prices = $post['cat_price'] ?? [];
        $quotas = $post['cat_quota'] ?? [];
        $rows = [];
        $seen = [];
        foreach ($names as $i => $name) {
            $name  = trim((string) $name);
            $price = trim((string) ($prices[$i] ?? ''));
            $quota = trim((string) ($quotas[$i] ?? ''));
            if ($name === '' && $price === '' && $quota === '') {
                continue;
            }
            if ($name === '' || mb_strlen($name) > 100) {
                return [[], 'Each ticket category needs a name (max 100 characters).'];
            }
            if (!is_numeric($price) || (float) $price < 0) {
                return [[], "Category \"$name\": price must be 0 or more."];
            }
            if (!ctype_digit($quota)) {
                return [[], "Category \"$name\": quota must be a whole number (0 or more)."];
            }
            $key = mb_strtolower($name);
            if (isset($seen[$key])) {
                return [[], "Category name \"$name\" is used twice."];
            }
            $seen[$key] = true;
            $rows[] = [
                'id'    => (int) ($ids[$i] ?? 0),
                'name'  => $name,
                'price' => (float) $price,
                'quota' => (int) $quota,
            ];
        }
        return [$rows, null];
    }

    /**
     * Saves the submitted categories of one event (call inside a transaction).
     * Existing rows (with id) are updated, new rows are inserted, and rows left out of the form are
     * deleted only when nobody has ordered in them. Returns an error message or null.
     */
    public function saveForEvent($event_id, array $rows) {
        $existing = [];
        foreach ($this->readByEvent($event_id) as $c) {
            $existing[(int) $c['id']] = $c;
        }
        $keep = [];
        foreach ($rows as $r) {
            if ($r['id'] && isset($existing[$r['id']])) {
                $c = $existing[$r['id']];
                $used = (int) $c['sold'] + $this->heldQty($c['id']);
                if ($r['quota'] < $used) {
                    return "Category \"{$r['name']}\": quota cannot be lower than the {$used} ticket(s) already sold or held.";
                }
                $st = $this->conn->prepare("UPDATE " . $this->table_name . " SET name = ?, price = ?, quota = ? WHERE id = ? AND event_id = ?");
                $st->execute([$r['name'], $r['price'], $r['quota'], $r['id'], (int) $event_id]);
                $keep[$r['id']] = true;
            } else {
                $st = $this->conn->prepare("INSERT INTO " . $this->table_name . " (event_id, name, price, quota, sold) VALUES (?, ?, ?, ?, 0)");
                $st->execute([(int) $event_id, $r['name'], $r['price'], $r['quota']]);
            }
        }
        foreach ($existing as $id => $c) {
            if (isset($keep[$id])) continue;
            if ($this->hasOrders($id) || (int) $c['sold'] > 0) {
                return "Category \"{$c['name']}\" already has orders and cannot be removed. Set its quota to what is already sold instead.";
            }
            $st = $this->conn->prepare("DELETE FROM " . $this->table_name . " WHERE id = ? AND event_id = ?");
            $st->execute([$id, (int) $event_id]);
        }
        return null;
    }
}
