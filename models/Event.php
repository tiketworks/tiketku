<?php
class Event {
    private $conn;
    private $table_name = "events";

    public $id;
    public $name;
    public $event_date;
    public $venue;
    public $description;
    public $image_url;
    public $location_detail;
    public $capacity;
    public $price;
    public $organizer_id;
    public $organizer_name;
    // US-16: pending | approved | rejected. Only 'approved' events are shown in the catalog.
    public $approval_status = 'approved';
    public $approval_note;

    public function __construct($db) {
        $this->conn = $db;
    }

    public function readAll($search = '', $organizerId = null, $onlyApproved = false) {
        $query = "SELECT e.*, o.name as organizer_name
                  FROM " . $this->table_name . " e
                  LEFT JOIN organizers o ON e.organizer_id = o.id";
        $where = [];
        if (!empty($search)) {
            $where[] = "(e.name LIKE :search OR e.venue LIKE :search OR o.name LIKE :search)";
        }
        if (!empty($organizerId)) {
            $where[] = "e.organizer_id = :organizer_id";
        }
        if ($onlyApproved) {
            $where[] = "e.approval_status = 'approved'";
        }
        if ($where) {
            $query .= " WHERE " . implode(" AND ", $where);
        }
        $query .= " ORDER BY e.event_date ASC";
        $stmt = $this->conn->prepare($query);
        if (!empty($search)) {
            $like = '%' . $search . '%';
            $stmt->bindParam(':search', $like);
        }
        if (!empty($organizerId)) {
            $organizerId = (int) $organizerId;
            $stmt->bindParam(':organizer_id', $organizerId, PDO::PARAM_INT);
        }
        $stmt->execute();
        return $stmt;
    }

    public function create() {
        $query = "INSERT INTO " . $this->table_name . "
                  SET name=:name, event_date=:event_date, venue=:venue,
                      description=:description, image_url=:image_url,
                      location_detail=:location_detail,
                      capacity=:capacity, price=:price, organizer_id=:organizer_id,
                      approval_status=:approval_status";
        $stmt = $this->conn->prepare($query);

        $this->name            = htmlspecialchars(strip_tags($this->name));
        $this->event_date      = htmlspecialchars(strip_tags($this->event_date));
        $this->venue           = htmlspecialchars(strip_tags($this->venue));
        $this->description     = htmlspecialchars(strip_tags($this->description));
        $this->image_url       = htmlspecialchars(strip_tags($this->image_url));
        $this->location_detail = htmlspecialchars(strip_tags($this->location_detail));
        $this->capacity        = htmlspecialchars(strip_tags($this->capacity));
        $this->price           = htmlspecialchars(strip_tags($this->price));
        $this->organizer_id    = htmlspecialchars(strip_tags($this->organizer_id));
        $approval              = in_array($this->approval_status, ['pending', 'approved', 'rejected'], true)
                                 ? $this->approval_status : 'pending';

        $stmt->bindParam(':approval_status', $approval);
        $stmt->bindParam(':name',            $this->name);
        $stmt->bindParam(':event_date',      $this->event_date);
        $stmt->bindParam(':venue',           $this->venue);
        $stmt->bindParam(':description',     $this->description);
        $stmt->bindParam(':image_url',       $this->image_url);
        $stmt->bindParam(':location_detail', $this->location_detail);
        $stmt->bindParam(':capacity',        $this->capacity);
        $stmt->bindParam(':price',           $this->price);
        $stmt->bindParam(':organizer_id',    $this->organizer_id);

        return $stmt->execute();
    }

    public function readOne() {
        $query = "SELECT e.*, o.name as organizer_name
                  FROM " . $this->table_name . " e
                  LEFT JOIN organizers o ON e.organizer_id = o.id
                  WHERE e.id = ? LIMIT 0,1";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(1, $this->id);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row) {
            $this->name            = $row['name'];
            $this->event_date      = $row['event_date'];
            $this->venue           = $row['venue'];
            $this->description     = $row['description']     ?? '';
            $this->image_url       = $row['image_url']       ?? '';
            $this->location_detail = $row['location_detail'] ?? '';
            $this->capacity        = $row['capacity'];
            $this->price           = $row['price'];
            $this->organizer_id    = $row['organizer_id'];
            $this->organizer_name  = $row['organizer_name'];
            $this->approval_status = $row['approval_status'] ?? 'approved';
            $this->approval_note   = $row['approval_note']   ?? null;
            return true;
        }
        return false;
    }

    public function update() {
        $query = "UPDATE " . $this->table_name . "
                  SET name=:name, event_date=:event_date, venue=:venue,
                      description=:description, image_url=:image_url,
                      location_detail=:location_detail,
                      capacity=:capacity, price=:price, organizer_id=:organizer_id
                  WHERE id=:id";
        $stmt = $this->conn->prepare($query);

        $this->name            = htmlspecialchars(strip_tags($this->name));
        $this->event_date      = htmlspecialchars(strip_tags($this->event_date));
        $this->venue           = htmlspecialchars(strip_tags($this->venue));
        $this->description     = htmlspecialchars(strip_tags($this->description));
        $this->image_url       = htmlspecialchars(strip_tags($this->image_url));
        $this->location_detail = htmlspecialchars(strip_tags($this->location_detail));
        $this->capacity        = htmlspecialchars(strip_tags($this->capacity));
        $this->price           = htmlspecialchars(strip_tags($this->price));
        $this->organizer_id    = htmlspecialchars(strip_tags($this->organizer_id));
        $this->id              = htmlspecialchars(strip_tags($this->id));

        $stmt->bindParam(':name',            $this->name);
        $stmt->bindParam(':event_date',      $this->event_date);
        $stmt->bindParam(':venue',           $this->venue);
        $stmt->bindParam(':description',     $this->description);
        $stmt->bindParam(':image_url',       $this->image_url);
        $stmt->bindParam(':location_detail', $this->location_detail);
        $stmt->bindParam(':capacity',        $this->capacity);
        $stmt->bindParam(':price',           $this->price);
        $stmt->bindParam(':organizer_id',    $this->organizer_id);
        $stmt->bindParam(':id',              $this->id);

        return $stmt->execute();
    }

    /** Admin decision (US-16). $status is 'approved' or 'rejected'; a rejection keeps its reason. */
    public function setApproval($id, $status, $note = null) {
        if (!in_array($status, ['approved', 'rejected'], true)) {
            return false;
        }
        $stmt = $this->conn->prepare(
            "UPDATE " . $this->table_name . "
             SET approval_status = :status, approval_note = :note, decided_at = NOW()
             WHERE id = :id");
        $stmt->bindValue(':status', $status);
        $stmt->bindValue(':note', ($note === null || $note === '') ? null : $note);
        $stmt->bindValue(':id', (int) $id, PDO::PARAM_INT);
        return $stmt->execute();
    }

    /** An organizer fixed a rejected event: send it back to the admin queue. */
    public function resubmit($id) {
        $stmt = $this->conn->prepare(
            "UPDATE " . $this->table_name . "
             SET approval_status = 'pending', approval_note = NULL, decided_at = NULL
             WHERE id = :id AND approval_status = 'rejected'");
        $stmt->bindValue(':id', (int) $id, PDO::PARAM_INT);
        return $stmt->execute();
    }

    /** Events of one status (newest first) with the organization name, for the admin approval page. */
    public function readByApproval($status) {
        $stmt = $this->conn->prepare(
            "SELECT e.*, o.name AS organizer_name
             FROM " . $this->table_name . " e
             LEFT JOIN organizers o ON e.organizer_id = o.id
             WHERE e.approval_status = :status
             ORDER BY e.created_at DESC, e.id DESC");
        $stmt->bindValue(':status', $status);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function countPending() {
        return (int) $this->conn->query("SELECT COUNT(*) FROM " . $this->table_name . " WHERE approval_status = 'pending'")->fetchColumn();
    }

    public function delete() {
        $query = "DELETE FROM " . $this->table_name . " WHERE id = ?";
        $stmt  = $this->conn->prepare($query);
        $this->id = htmlspecialchars(strip_tags($this->id));
        $stmt->bindParam(1, $this->id);
        return $stmt->execute();
    }

    public function getConfirmedTicketsCount() {
        $query = "SELECT COALESCE(SUM(qty), 0) as count FROM tickets 
                WHERE event_id = ? AND status IN ('confirmed', 'pending')";
        $stmt  = $this->conn->prepare($query);
        $stmt->bindParam(1, $this->id);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row['count'];
    }

    public function getCategories() {
        $query = "SELECT * FROM ticket_categories WHERE event_id = ? ORDER BY price ASC";
        $stmt  = $this->conn->prepare($query);
        $stmt->bindParam(1, $this->id);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * True when the event has already started, so ticket sales are closed.
     * events.event_date is a DATETIME in Asia/Jakarta. A missing or invalid date counts as
     * started (refuse the sale). $now is only a parameter so tests can fix the time.
     */
    public static function hasStarted($eventDate, $now = null): bool {
        $tz = new DateTimeZone('Asia/Jakarta');
        if (empty($eventDate)) {
            return true;
        }
        try {
            $start = new DateTime($eventDate, $tz);
        } catch (Exception $e) {
            return true;
        }
        $now = $now instanceof DateTime ? $now : new DateTime('now', $tz);
        return $start <= $now;
    }
}

?>