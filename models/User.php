<?php
class User {
    private $conn;
    private $table_name = "users";

    public $id;
    public $name;
    public $email;
    public $phone;
    public $password;

    public function __construct($db) {
        $this->conn = $db;
    }

    // US-18: every organization has at most this many organizer accounts (3 to 5 are planned).
    const MAX_ORGANIZER_ACCOUNTS = 5;
    const MIN_ORGANIZER_ACCOUNTS = 3;

    public function readAll() {
        $query = "SELECT u.*, o.name AS organizer_name FROM " . $this->table_name . " u
                  LEFT JOIN organizers o ON u.organizer_id = o.id
                  ORDER BY u.name ASC";
        $stmt  = $this->conn->prepare($query);
        $stmt->execute();
        return $stmt;
    }

    public function create() {
        $query = "INSERT INTO " . $this->table_name . " SET name=:name, email=:email, phone=:phone, password=:password";
        $stmt  = $this->conn->prepare($query);

        // Store plain text. The views escape on output, so escaping here too would show "Ma&#039;ruf".
        $this->name     = trim(strip_tags($this->name));
        $this->email    = trim(strip_tags($this->email));
        $this->phone    = trim(strip_tags($this->phone));
        // Hash the raw password. Never sanitize it first: that would alter what the user typed.
        $this->password = password_hash($this->password, PASSWORD_DEFAULT);

        $stmt->bindParam(":name",     $this->name);
        $stmt->bindParam(":email",    $this->email);
        $stmt->bindParam(":phone",    $this->phone);
        $stmt->bindParam(":password", $this->password);

        if ($stmt->execute()) {
            $this->id = $this->conn->lastInsertId();
            return true;
        }
        return false;
    }

    /** Number of organizer accounts per organization id, e.g. [1 => 3, 2 => 1]. */
    public function organizerAccountCounts() {
        $stmt = $this->conn->query("SELECT organizer_id, COUNT(*) AS n FROM " . $this->table_name . "
                                    WHERE role = 'organizer' AND organizer_id IS NOT NULL
                                    GROUP BY organizer_id");
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out[(int) $r['organizer_id']] = (int) $r['n'];
        }
        return $out;
    }

    /**
     * US-18: admin creates an organizer account linked to one organization.
     * Returns ['ok' => true, 'id' => n] or ['ok' => false, 'error' => 'message'].
     */
    public function createOrganizerAccount($name, $email, $phone, $password, $organizerId) {
        $name  = trim(strip_tags((string) $name));
        $email = trim((string) $email);
        $phone = trim(strip_tags((string) $phone));
        $organizerId = (int) $organizerId;

        if ($name === '') {
            return ['ok' => false, 'error' => 'Please enter a name.'];
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'error' => 'Please enter a valid email address.'];
        }
        if (strlen((string) $password) < 8) {
            return ['ok' => false, 'error' => 'The password must be at least 8 characters.'];
        }

        $ownTransaction = !$this->conn->inTransaction();
        try {
            if ($ownTransaction) {
                $this->conn->beginTransaction();
            }
            // Lock the organization row so two admins cannot both add the last free slot.
            $lock = $this->conn->prepare("SELECT id FROM organizers WHERE id = :id FOR UPDATE");
            $lock->bindValue(':id', $organizerId, PDO::PARAM_INT);
            $lock->execute();
            if (!$lock->fetchColumn()) {
                throw new InvalidArgumentException('Please choose an organization.');
            }
            if ($this->emailExists($email)) {
                throw new InvalidArgumentException('That email is already registered.');
            }
            $count = $this->organizerAccountCounts()[$organizerId] ?? 0;
            if ($count >= self::MAX_ORGANIZER_ACCOUNTS) {
                throw new InvalidArgumentException('This organization already has ' . self::MAX_ORGANIZER_ACCOUNTS . ' organizer accounts (the maximum).');
            }

            $stmt = $this->conn->prepare(
                "INSERT INTO " . $this->table_name . " (name, email, phone, password, role, organizer_id)
                 VALUES (:name, :email, :phone, :password, 'organizer', :oid)");
            $stmt->bindValue(':name', $name);
            $stmt->bindValue(':email', $email);
            $stmt->bindValue(':phone', $phone);
            $stmt->bindValue(':password', password_hash((string) $password, PASSWORD_DEFAULT));
            $stmt->bindValue(':oid', $organizerId, PDO::PARAM_INT);
            $stmt->execute();
            $id = (int) $this->conn->lastInsertId();

            if ($ownTransaction) {
                $this->conn->commit();
            }
            return ['ok' => true, 'id' => $id];
        } catch (InvalidArgumentException $e) {
            if ($ownTransaction && $this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            return ['ok' => false, 'error' => $e->getMessage()];
        } catch (Throwable $e) {
            if ($ownTransaction && $this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            return ['ok' => false, 'error' => 'The account could not be saved. Please try again.'];
        }
    }

    public function delete() {
        $query = "DELETE FROM " . $this->table_name . " WHERE id = ?";
        $stmt  = $this->conn->prepare($query);
        $this->id = htmlspecialchars(strip_tags($this->id));
        $stmt->bindParam(1, $this->id);
        return $stmt->execute();
    }

    public function readOne() {
        $query = "SELECT * FROM " . $this->table_name . " WHERE id = ? LIMIT 0,1";
        $stmt  = $this->conn->prepare($query);
        $stmt->bindParam(1, $this->id);
        $stmt->execute();
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function emailExists($email) {
        $query = "SELECT id FROM " . $this->table_name . " WHERE email = ? LIMIT 0,1";
        $stmt  = $this->conn->prepare($query);
        $stmt->bindParam(1, $email);
        $stmt->execute();
        return $stmt->rowCount() > 0;
    }

    public function login($email, $password) {
        $query = "SELECT * FROM " . $this->table_name . " WHERE email = ? LIMIT 0,1";
        $stmt  = $this->conn->prepare($query);
        $stmt->bindParam(1, $email);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            return false;
        }

        $stored = $row['password'];
        if (password_verify($password, $stored)) {
            if (password_needs_rehash($stored, PASSWORD_DEFAULT)) {
                $this->upgradeHash($row['id'], $password);
            }
            return $row;
        }

        // Legacy rows still hold plaintext passwords: accept once, then upgrade to a hash.
        if (password_get_info($stored)['algo'] === null && hash_equals($stored, $password)) {
            $this->upgradeHash($row['id'], $password);
            return $row;
        }
        return false;
    }

    private function upgradeHash($id, $plainPassword) {
        $stmt = $this->conn->prepare("UPDATE " . $this->table_name . " SET password = ? WHERE id = ?");
        $stmt->execute([password_hash($plainPassword, PASSWORD_DEFAULT), $id]);
    }
}
?>
