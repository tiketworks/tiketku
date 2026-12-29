<?php
require_once __DIR__ . '/../models/Event.php';
require_once __DIR__ . '/../models/Organizer.php';
require_once __DIR__ . '/../models/TicketCategory.php';
require_once __DIR__ . '/../models/Ticket.php';

class EventController {
    private $db;
    private $event;
    private $organizer;
    private $category;

    // Path folder upload relatif dari public/
    private $uploadDir = __DIR__ . '/../public/uploads/events/';
    private $uploadUrl = '/event_ticketing/public/uploads/events/';

    public function __construct($db) {
        $this->db        = $db;
        $this->event     = new Event($db);
        $this->organizer = new Organizer($db);
        $this->category  = new TicketCategory($db);
    }

    public function index() {
        $search = trim($_GET['search'] ?? '');

        // Organization filter (US-03): only a positive integer is accepted, anything else is ignored.
        $organizerId = (isset($_GET['organizer']) && ctype_digit((string) $_GET['organizer']))
            ? (int) $_GET['organizer'] : 0;

        $organizers = $this->organizer->readAll()->fetchAll(PDO::FETCH_ASSOC);
        $selectedOrganizerName = null;
        foreach ($organizers as $o) {
            if ((int) $o['id'] === $organizerId) {
                $selectedOrganizerName = $o['name'];
            }
        }

        // US-16: the public catalog only lists events the admin approved.
        $stmt   = $this->event->readAll($search, $organizerId, true);
        $events = $stmt->fetchAll(PDO::FETCH_ASSOC);
        require_once __DIR__ . '/../views/events/index.php';
    }

    public function detail() {
        if (!isset($_GET['id'])) {
            header("Location: /event_ticketing/public/index.php?controller=event&action=index");
            exit;
        }
        $this->event->id = $_GET['id'];
        if (!$this->event->readOne()) {
            header("Location: /event_ticketing/public/index.php?controller=event&action=index");
            exit;
        }
        // US-16: a pending or rejected event is only visible to the people who manage it.
        if ($this->event->approval_status !== 'approved'
            && !(Auth::isLoggedIn() && Auth::canManageEvent($this->event->organizer_id))) {
            Auth::redirect('controller=event&action=index&error=event_not_open');
        }
        (new Ticket($this->db))->expirePending();
        $event      = $this->event;
        $categories = $this->category->readByEventWithAvailability($this->event->id);
        require_once __DIR__ . '/../views/events/detail.php';
    }

    public function create() {
        if (!Auth::isEventManager()) {
            Auth::redirect('controller=event&action=index&error=forbidden');
        }

        $uploadError = null;

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->event->name            = $_POST['name'];
            $this->event->event_date      = $_POST['event_date'];
            $this->event->venue           = $_POST['venue'];
            $this->event->description     = $_POST['description']     ?? '';
            $this->event->location_detail = $_POST['location_detail'] ?? '';
            $this->event->capacity        = $_POST['capacity'];
            $this->event->price           = $_POST['price'];
            // Organizers always create events for their own organization (never trust the form).
            $this->event->organizer_id    = Auth::isAdmin() ? $_POST['organizer_id'] : Auth::organizerId();
            // US-16: events of organizers wait for the admin; events made by the admin are approved at once.
            $this->event->approval_status = Auth::isAdmin() ? 'approved' : 'pending';

            // Handle upload foto
            $this->event->image_url = $_POST['image_url'] ?? '';
            if (isset($_FILES['image_file']) && $_FILES['image_file']['error'] === UPLOAD_ERR_OK) {
                $result = $this->handleUpload($_FILES['image_file']);
                if ($result['success']) {
                    $this->event->image_url = $result['url'];
                } else {
                    $uploadError = $result['error'];
                }
            }

            [$catRows, $catError] = TicketCategory::parseForm($_POST);
            if ($catError) {
                $uploadError = $catError;
            }
            if (!$uploadError) {
                $uploadError = $this->checkRules($catRows, null);
            }

            if (!$uploadError) {
                try {
                    $this->db->beginTransaction();
                    if (!$this->event->create()) {
                        throw new RuntimeException('Event was not created.');
                    }
                    $newId = (int) $this->db->lastInsertId();
                    $saveError = $this->category->saveForEvent($newId, $catRows);
                    if ($saveError) {
                        throw new InvalidArgumentException($saveError);
                    }
                    $this->db->commit();
                    if (Auth::isAdmin()) {
                        header("Location: /event_ticketing/public/index.php?controller=event&action=index&success=added");
                    } else {
                        header("Location: /event_ticketing/public/index.php?controller=report&action=index&success=submitted");
                    }
                    exit;
                } catch (Throwable $e) {
                    if ($this->db->inTransaction()) {
                        $this->db->rollBack();
                    }
                    $uploadError = $e instanceof InvalidArgumentException ? $e->getMessage() : 'The event could not be saved. Please try again.';
                }
            }
            $postedCategories = $this->postedCategories();
        }

        $organizers = $this->organizersForCurrentUser();
        require_once __DIR__ . '/../views/events/create.php';
    }

    public function edit() {
        if (!Auth::isEventManager()) {
            Auth::redirect('controller=event&action=index&error=forbidden');
        }

        $uploadError = null;

        if (isset($_GET['id'])) {
            $this->event->id = $_GET['id'];

            // Load first, then check ownership BEFORE handling any POST data.
            if (!$this->event->readOne()) {
                Auth::redirect('controller=event&action=index');
            }
            if (!Auth::canManageEvent($this->event->organizer_id)) {
                Auth::redirect('controller=event&action=index&error=forbidden');
            }
            $ownerId = $this->event->organizer_id;
            $wasRejected = ($this->event->approval_status === 'rejected');
            $oldDate = $this->event->event_date;

            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                $this->event->name            = $_POST['name'];
                $this->event->event_date      = $_POST['event_date'];
                $this->event->venue           = $_POST['venue'];
                $this->event->description     = $_POST['description']     ?? '';
                $this->event->location_detail = $_POST['location_detail'] ?? '';
                $this->event->capacity        = $_POST['capacity'];
                $this->event->price           = $_POST['price'];
                // Only admin may move an event to another organizer.
                $this->event->organizer_id    = Auth::isAdmin() ? $_POST['organizer_id'] : $ownerId;

                // Mulai dari foto yang sudah ada
                $this->event->image_url = $_POST['image_url_existing'] ?? '';

                // Kalau ada file baru di-upload, pakai itu
                if (isset($_FILES['image_file']) && $_FILES['image_file']['error'] === UPLOAD_ERR_OK) {
                    $result = $this->handleUpload($_FILES['image_file']);
                    if ($result['success']) {
                        $this->event->image_url = $result['url'];
                    } else {
                        $uploadError = $result['error'];
                    }
                }
                // Kalau ada URL baru diketik, pakai itu (override file)
                if (!empty(trim($_POST['image_url'] ?? ''))) {
                    $this->event->image_url = trim($_POST['image_url']);
                }

                [$catRows, $catError] = TicketCategory::parseForm($_POST);
                if ($catError) {
                    $uploadError = $catError;
                }
                if (!$uploadError) {
                    $uploadError = $this->checkRules($catRows, $oldDate);
                }

                if (!$uploadError) {
                    try {
                        $this->db->beginTransaction();
                        if (!$this->event->update()) {
                            throw new RuntimeException('Event was not updated.');
                        }
                        $saveError = $this->category->saveForEvent($this->event->id, $catRows);
                        if ($saveError) {
                            throw new InvalidArgumentException($saveError);
                        }
                        // US-16: an organizer who fixes a rejected event sends it back to the admin.
                        if (!Auth::isAdmin() && $wasRejected) {
                            $this->event->resubmit($this->event->id);
                        }
                        $this->db->commit();
                        header("Location: /event_ticketing/public/index.php?controller=event&action=detail&id={$this->event->id}&success=updated");
                        exit;
                    } catch (Throwable $e) {
                        if ($this->db->inTransaction()) {
                            $this->db->rollBack();
                        }
                        $uploadError = $e instanceof InvalidArgumentException ? $e->getMessage() : 'The event could not be saved. Please try again.';
                    }
                }
                $postedCategories = $this->postedCategories();
            }

            $this->event->readOne();
            if (!isset($postedCategories)) {
                $postedCategories = $this->category->readByEvent($this->event->id);
            }
            $organizers = $this->organizersForCurrentUser();
            require_once __DIR__ . '/../views/events/edit.php';
        }
    }

    public function delete() {
        if (!Auth::isEventManager()) {
            Auth::redirect('controller=event&action=index&error=forbidden');
        }
        if (isset($_GET['id'])) {
            $this->event->id = $_GET['id'];
            if (!$this->event->readOne()) {
                Auth::redirect('controller=event&action=index');
            }
            if (!Auth::canManageEvent($this->event->organizer_id)) {
                Auth::redirect('controller=event&action=index&error=forbidden');
            }
            $st = $this->db->prepare("SELECT COUNT(*) FROM tickets WHERE event_id = ? AND status IN ('pending','confirmed')");
            $st->execute([(int) $this->event->id]);
            if ((int) $st->fetchColumn() > 0) {
                Auth::redirect('controller=event&action=detail&id=' . (int) $this->event->id . '&error=has_orders');
            }
            $this->event->delete();
            header("Location: /event_ticketing/public/index.php?controller=event&action=index&success=deleted");
            exit;
        }
    }

    // ── US-16: admin approves or rejects events ─────────────
    private function requireAdminPost() {
        if (!Auth::isAdmin()) {
            Auth::redirect('controller=event&action=index&error=forbidden');
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            Auth::redirect('controller=event&action=approvals');
        }
    }

    public function approvals() {
        if (!Auth::isAdmin()) {
            Auth::redirect('controller=event&action=index&error=forbidden');
        }
        $pending  = $this->event->readByApproval('pending');
        $rejected = $this->event->readByApproval('rejected');
        require_once __DIR__ . '/../views/events/approvals.php';
    }

    public function approve() {
        $this->requireAdminPost();
        $id = (int) ($_GET['id'] ?? 0);
        $this->event->id = $id;
        if (!$id || !$this->event->readOne() || $this->event->approval_status === 'approved') {
            Auth::redirect('controller=event&action=approvals&error=not_pending');
        }
        $this->event->setApproval($id, 'approved', null);
        Auth::redirect('controller=event&action=approvals&success=event_approved');
    }

    public function reject() {
        $this->requireAdminPost();
        $id   = (int) ($_GET['id'] ?? 0);
        $note = mb_substr(trim($_POST['note'] ?? ''), 0, 255);
        $this->event->id = $id;
        if (!$id || !$this->event->readOne() || $this->event->approval_status !== 'pending') {
            Auth::redirect('controller=event&action=approvals&error=not_pending');
        }
        if ($note === '') {
            Auth::redirect('controller=event&action=approvals&error=note_required');
        }
        $this->event->setApproval($id, 'rejected', $note);
        Auth::redirect('controller=event&action=approvals&success=event_rejected');
    }

    // Admin sees every organizer; an organizer only sees their own organization.
    /** Category rows as typed in the form, so they are not lost when saving fails. */
    private function postedCategories() {
        $rows = [];
        foreach (($_POST['cat_name'] ?? []) as $i => $name) {
            $rows[] = [
                'id'    => (int) ($_POST['cat_id'][$i] ?? 0),
                'name'  => (string) $name,
                'price' => (string) ($_POST['cat_price'][$i] ?? ''),
                'quota' => (string) ($_POST['cat_quota'][$i] ?? ''),
            ];
        }
        return $rows;
    }

    private function organizersForCurrentUser() {
        $all = $this->organizer->readAll()->fetchAll(PDO::FETCH_ASSOC);
        if (Auth::isAdmin()) {
            return $all;
        }
        return array_values(array_filter($all, function ($o) {
            return (int) $o['id'] === Auth::organizerId();
        }));
    }

    // ── Handle file upload ──────────────────────────────────
    private function handleUpload($file) {
        $allowedExt   = ['jpg', 'jpeg', 'png', 'webp'];
        $allowedTypes = ['image/jpeg', 'image/png', 'image/webp'];
        $maxSize      = 5 * 1024 * 1024; // 5 MB

        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        // Check the real file content, not the type the browser claims.
        $realType = is_uploaded_file($file['tmp_name']) ? (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']) : '';

        if (!in_array($ext, $allowedExt, true) || !in_array($realType, $allowedTypes, true)) {
            return ['success' => false, 'error' => 'File format is not supported. Use JPG, PNG or WebP only.'];
        }
        if ($file['size'] > $maxSize) {
            return ['success' => false, 'error' => 'File is too large. Maximum size is 5 MB.'];
        }

        // Create a folder if one doesn't already exist
        if (!is_dir($this->uploadDir)) {
            mkdir($this->uploadDir, 0755, true);
        }

        // Unique filename
        $filename = 'event_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        $destPath = $this->uploadDir . $filename;

        if (move_uploaded_file($file['tmp_name'], $destPath)) {
            return ['success' => true, 'url' => $this->uploadUrl . $filename];
        }

        return ['success' => false, 'error' => 'The file could not be saved. Make sure the folder uploads/events/ is writable.'];
    }
    /** Date must be in the future (only when it changed) and category quotas must fit the capacity. */
    private function checkRules(array $catRows, $oldDate) {
        $date = $_POST['event_date'] ?? '';
        $changed = $oldDate === null
            || date('Y-m-d H:i', strtotime($date)) !== date('Y-m-d H:i', strtotime($oldDate));
        if ($changed && Event::hasStarted($date)) {
            return 'The event date must be in the future.';
        }
        if (array_sum(array_column($catRows, 'quota')) > (int) ($_POST['capacity'] ?? 0)) {
            return 'Total category quota cannot exceed the event capacity.';
        }
        return null;
    }
}
?>