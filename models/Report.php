<?php
/**
 * Sales and participant numbers (US-10 organizer report, US-11 admin recap, US-13 export).
 * Definitions used everywhere:
 *   sold      = tickets (qty) of CONFIRMED orders
 *   pending   = tickets of orders still waiting for payment and not expired
 *   remaining = capacity - sold - pending (never below 0)
 *   revenue   = sum of PAID payments
 */
class Report {
    private $conn;

    public function __construct($db) {
        $this->conn = $db;
    }

    /** One row per event. $organizerId = null means every organization (admin). */
    public function eventStats($organizerId = null, $eventId = null) {
        $sql = "SELECT e.id, e.name, e.event_date, e.venue, e.capacity, e.approval_status, e.approval_note,
                       e.organizer_id, o.name AS organizer_name,
                       COALESCE(SUM(CASE WHEN t.status = 'confirmed' THEN t.qty ELSE 0 END), 0) AS sold,
                       COALESCE(SUM(CASE WHEN t.status = 'pending' AND (t.expires_at IS NULL OR t.expires_at >= NOW())
                                         THEN t.qty ELSE 0 END), 0) AS pending_qty,
                       COALESCE(SUM(CASE WHEN p.status = 'paid' AND t.status = 'confirmed' THEN 1 ELSE 0 END), 0) AS confirmed_payments,
                       COALESCE(SUM(CASE WHEN t.status = 'confirmed' THEN 1 ELSE 0 END), 0) AS participants,
                       COALESCE(SUM(CASE WHEN t.status = 'confirmed' AND t.checked_in_at IS NOT NULL THEN 1 ELSE 0 END), 0) AS checked_in,
                       COALESCE(SUM(CASE WHEN p.status = 'paid' AND t.status = 'confirmed' THEN p.amount ELSE 0 END), 0) AS revenue
                FROM events e
                LEFT JOIN organizers o ON e.organizer_id = o.id
                LEFT JOIN tickets t    ON t.event_id = e.id
                LEFT JOIN payments p   ON p.ticket_id = t.id";
        $where  = [];
        $params = [];
        if ($organizerId !== null) {
            $where[] = 'e.organizer_id = :oid';
            $params[':oid'] = (int) $organizerId;
        }
        if ($eventId !== null) {
            $where[] = 'e.id = :eid';
            $params[':eid'] = (int) $eventId;
        }
        if ($where) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= ' GROUP BY e.id, o.name ORDER BY o.name ASC, e.event_date ASC';

        $stmt = $this->conn->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v, PDO::PARAM_INT);
        }
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $i => $r) {
            $rows[$i]['remaining'] = self::remaining($r['capacity'], $r['sold'], $r['pending_qty']);
        }
        return $rows;
    }

    public static function remaining($capacity, $sold, $pending): int {
        return max(0, (int) $capacity - (int) $sold - (int) $pending);
    }

    /** Admin recap per organization: totals over the rows of eventStats(). */
    public static function summarizeByOrganization(array $stats): array {
        $out = [];
        foreach ($stats as $r) {
            $key = (int) $r['organizer_id'];
            if (!isset($out[$key])) {
                $out[$key] = ['organizer_id' => $key, 'organizer_name' => $r['organizer_name'],
                              'events' => 0, 'participants' => 0, 'sold' => 0, 'revenue' => 0.0, 'remaining' => 0];
            }
            $out[$key]['events']++;
            $out[$key]['participants'] += (int) $r['participants'];
            $out[$key]['sold']         += (int) $r['sold'];
            $out[$key]['revenue']      += (float) $r['revenue'];
            $out[$key]['remaining']    += (int) $r['remaining'];
        }
        return array_values($out);
    }

    /**
     * Orders of one event that are not cancelled, searchable by name or ticket code.
     * LIKE wildcards typed by the user are escaped so "50%" only matches a literal "50%".
     */
    public function participants($eventId, $search = '') {
        $sql = "SELECT t.id, t.ticket_code, t.qty, t.status AS ticket_status, t.checked_in_at,
                       u.name AS user_name, u.email AS user_email,
                       c.name AS category_name, p.status AS payment_status
                FROM tickets t
                JOIN users u ON t.user_id = u.id
                LEFT JOIN ticket_categories c ON t.category_id = c.id
                LEFT JOIN payments p ON p.ticket_id = t.id
                WHERE t.event_id = :eid AND t.status <> 'cancelled'";
        $search = trim((string) $search);
        if ($search !== '') {
            $sql .= " AND (u.name LIKE :q1 OR t.ticket_code LIKE :q2)";
        }
        $sql .= " ORDER BY u.name ASC, t.id ASC";

        $stmt = $this->conn->prepare($sql);
        $stmt->bindValue(':eid', (int) $eventId, PDO::PARAM_INT);
        if ($search !== '') {
            $like = '%' . addcslashes($search, '%_\\') . '%';
            $stmt->bindValue(':q1', $like);
            $stmt->bindValue(':q2', $like);
        }
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Text shown for a participant row, shared by the page and the CSV file. */
    public static function statusLabel(array $p): string {
        if ($p['ticket_status'] === 'confirmed') {
            return $p['checked_in_at'] ? 'Confirmed (checked in)' : 'Confirmed';
        }
        return $p['payment_status'] === 'submitted' ? 'Pending (proof uploaded)' : 'Pending (awaiting payment)';
    }
}
