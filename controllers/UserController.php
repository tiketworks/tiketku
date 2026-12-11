<?php
require_once __DIR__ . '/../models/User.php';

class UserController {
    private $db;
    private $user;

    public function __construct($db) {
        $this->db   = $db;
        $this->user = new User($db);
    }

    public function index() {
        if (!isset($_SESSION['is_admin']) || !$_SESSION['is_admin']) {
            header("Location: /event_ticketing/public/index.php?controller=event&action=index");
            exit;
        }
        $stmt  = $this->user->readAll();
        $users = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $counts = $this->user->organizerAccountCounts();
        require_once __DIR__ . '/../models/Organizer.php';
        $organizers = (new Organizer($this->db))->readAll()->fetchAll(PDO::FETCH_ASSOC);
        require_once __DIR__ . '/../views/users/index.php';
    }

    /** US-18: admin creates an organizer account for one organization. */
    public function createOrganizer() {
        if (!Auth::isAdmin()) {
            Auth::redirect('controller=event&action=index&error=forbidden');
        }
        require_once __DIR__ . '/../models/Organizer.php';
        $error = null;
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $res = $this->user->createOrganizerAccount(
                $_POST['name'] ?? '', $_POST['email'] ?? '', $_POST['phone'] ?? '',
                $_POST['password'] ?? '', $_POST['organizer_id'] ?? 0);
            if ($res['ok']) {
                Auth::redirect('controller=user&action=index&success=organizer_created');
            }
            $error = $res['error'];
        }
        $organizers = (new Organizer($this->db))->readAll()->fetchAll(PDO::FETCH_ASSOC);
        $counts     = $this->user->organizerAccountCounts();
        require_once __DIR__ . '/../views/users/create_organizer.php';
    }

    public function delete() {
        if (!isset($_SESSION['is_admin']) || !$_SESSION['is_admin']) exit;
        if (isset($_GET['id'])) {
            $this->user->id = $_GET['id'];
            $this->user->delete();
            header("Location: /event_ticketing/public/index.php?controller=user&action=index&success=user_deleted");
            exit;
        }
    }
}
?>