<?php
require_once __DIR__ . '/../models/Report.php';
require_once __DIR__ . '/../models/Ticket.php';
require_once __DIR__ . '/../helpers/Csv.php';

/**
 * US-10 organizer report + participants, US-11 admin recap, US-13 CSV export, US-12 check-in.
 * Admin sees every event, an organizer only events of their own organization.
 */
class ReportController {
    private $db;
    private $report;
    private $ticket;

    public function __construct($db) {
        $this->db     = $db;
        $this->report = new Report($db);
        $this->ticket = new Ticket($db);
    }

    private function requireManager() {
        if (!Auth::isEventManager()) {
            Auth::redirect('controller=event&action=index&error=forbidden');
        }
    }

    /** Loads one event's stats row and checks the user may see it. */
    private function loadEvent() {
        $this->requireManager();
        $id   = (int) ($_GET['id'] ?? 0);
        $rows = $id ? $this->report->eventStats(null, $id) : [];
        if (!$rows || !Auth::canManageEvent($rows[0]['organizer_id'])) {
            Auth::redirect('controller=report&action=index&error=forbidden');
        }
        return $rows[0];
    }

    /** Organizer: own events. Admin: consolidated recap of all organizations. */
    public function index() {
        $this->requireManager();
        $this->ticket->expirePending();
        $isAdmin = Auth::isAdmin();
        $stats   = $this->report->eventStats($isAdmin ? null : Auth::organizerId());
        $orgSummary = $isAdmin ? Report::summarizeByOrganization($stats) : [];
        require_once __DIR__ . '/../views/reports/index.php';
    }

    public function event() {
        $this->ticket->expirePending();
        $stat   = $this->loadEvent();
        $search = trim($_GET['q'] ?? '');
        $participants = $this->report->participants($stat['id'], $search);
        require_once __DIR__ . '/../views/reports/event.php';
    }

    /** US-13: CSV with name, ticket category and status of every participant. */
    public function export() {
        $stat = $this->loadEvent();
        $rows = [];
        foreach ($this->report->participants($stat['id']) as $p) {
            $rows[] = [$p['user_name'], $p['category_name'] ?? '-', Report::statusLabel($p), $p['ticket_code'], $p['qty']];
        }
        $csv  = Csv::build(['Name', 'Ticket Category', 'Status', 'Ticket Code', 'Qty'], $rows);
        $file = 'participants-event-' . (int) $stat['id'] . '.csv';
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $file . '"');
        header('X-Content-Type-Options: nosniff');
        echo $csv;
        exit;
    }

    /** US-12: entrance check-in by scanning the QR code (or typing the ticket code). */
    public function checkin() {
        $stat   = $this->loadEvent();
        $result = null;
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $result = $this->ticket->checkIn($_POST['code'] ?? '', $stat['id']);
            $stat   = $this->report->eventStats(null, $stat['id'])[0];   // fresh check-in counter
        }
        require_once __DIR__ . '/../views/reports/checkin.php';
    }
}
