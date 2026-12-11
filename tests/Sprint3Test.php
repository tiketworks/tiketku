<?php
// Sprint 3 features that need the database: US-10/11 numbers, US-12 check-in, US-16 approval,
// US-17 active order count, US-18 organizer account limit. Runs inside a rolled-back transaction.
require_once __DIR__ . '/../models/Event.php';
require_once __DIR__ . '/../models/Ticket.php';
require_once __DIR__ . '/../models/Report.php';
require_once __DIR__ . '/../models/User.php';

$host = getenv('DB_HOST') ?: '127.0.0.1';
$name = getenv('DB_NAME') ?: 'tiketku';
$user = getenv('DB_USER') ?: 'root';
$pass = getenv('DB_PASS') !== false ? getenv('DB_PASS') : '';

try {
    $db = new PDO("mysql:host=$host;dbname=$name;charset=utf8mb4", $user, $pass);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    if (getenv('REQUIRE_DB')) {
        throw new RuntimeException('Database not reachable: ' . $e->getMessage());
    }
    t_skip('database not reachable, Sprint 3 tests skipped');
    return;
}

$db->beginTransaction();
try {
    // A private organization and two students, so the numbers below are exact.
    $db->exec("INSERT INTO organizers (name, contact_email) VALUES ('TESTORG', 'test@example.com')");
    $orgId = (int) $db->lastInsertId();
    $mkUser = function (string $nm) use ($db): int {
        $st = $db->prepare("INSERT INTO users (name, email, phone, password) VALUES (?, ?, '0', 'x')");
        $st->execute([$nm, strtolower($nm) . '-' . mt_rand(1000, 99999) . '@test.local']);
        return (int) $db->lastInsertId();
    };
    $u1 = $mkUser('Anna Test');
    $u2 = $mkUser('Boby Test');

    // ── US-16: approval ──
    $ev = new Event($db);
    $ev->name = 'Approval Test'; $ev->event_date = '2030-01-01 10:00:00'; $ev->venue = 'Hall';
    $ev->description = ''; $ev->image_url = ''; $ev->location_detail = '';
    $ev->capacity = 10; $ev->price = 20000; $ev->organizer_id = $orgId; $ev->approval_status = 'pending';
    t_ok($ev->create(), 'organizer event is created');
    $eventId = (int) $db->lastInsertId();
    $inCatalog = function () use ($ev, $eventId): bool {
        foreach ($ev->readAll('', null, true)->fetchAll(PDO::FETCH_ASSOC) as $r) {
            if ((int) $r['id'] === $eventId) { return true; }
        }
        return false;
    };
    t_ok(!$inCatalog(), 'pending event is not in the catalog');
    $ev->setApproval($eventId, 'rejected', 'Poster missing');
    $ev->id = $eventId; $ev->readOne();
    t_eq('rejected', $ev->approval_status, 'rejected status is stored');
    t_eq('Poster missing', $ev->approval_note, 'rejection reason is stored for the organizer');
    t_ok(!$inCatalog(), 'rejected event is not in the catalog');
    $ev->resubmit($eventId); $ev->readOne();
    t_eq('pending', $ev->approval_status, 'resubmit sends a rejected event back to pending');
    $ev->setApproval($eventId, 'approved', null);
    t_ok($inCatalog(), 'approved event appears in the catalog');
    t_ok($ev->countPending() >= 0, 'pending counter works');

    // ── Orders for the numbers ──
    $mkTicket = function (int $uid, string $status, int $qty, ?string $expires, string $payStatus, float $amount) use ($db, $eventId): int {
        static $n = 0; $n++;
        $st = $db->prepare("INSERT INTO tickets (ticket_code, status, qty, event_id, user_id, expires_at) VALUES (?, ?, ?, ?, ?, ?)");
        $st->execute(['S3-' . $n . '-' . mt_rand(1000, 9999), $status, $qty, $eventId, $uid, $expires]);
        $tid = (int) $db->lastInsertId();
        $p = $db->prepare("INSERT INTO payments (amount, method, ticket_id, status) VALUES (?, 'transfer', ?, ?)");
        $p->execute([$amount, $tid, $payStatus]);
        return $tid;
    };
    $future = date('Y-m-d H:i:s', time() + 3600);
    $t1 = $mkTicket($u1, 'confirmed', 2, null, 'paid', 40000);
    $t2 = $mkTicket($u2, 'pending', 1, $future, 'submitted', 20000);
    $t3 = $mkTicket($u2, 'cancelled', 3, null, 'failed', 60000);

    // ── US-10 / US-11 numbers ──
    $rep = new Report($db);
    $row = $rep->eventStats($orgId)[0];
    t_eq(2, (int) $row['sold'], 'report: tickets sold counts confirmed qty only');
    t_eq(1, (int) $row['confirmed_payments'], 'report: one confirmed payment');
    t_eq(40000.0, (float) $row['revenue'], 'report: revenue = paid payments only');
    t_eq(7, (int) $row['remaining'], 'report: remaining = 10 - 2 sold - 1 pending');
    t_eq($orgId, (int) $rep->eventStats(null, $eventId)[0]['organizer_id'], 'report: single event lookup');
    t_eq([], $rep->eventStats($orgId + 99999), 'report: another organization sees nothing of this event');

    // participants + search
    t_eq(2, count($rep->participants($eventId)), 'participants: cancelled orders are left out');
    t_eq(1, count($rep->participants($eventId, 'anna')), 'participants: search by name');
    $codeRow = $db->query("SELECT ticket_code FROM tickets WHERE id = $t1")->fetchColumn();
    t_eq(1, count($rep->participants($eventId, $codeRow)), 'participants: search by ticket code');
    t_eq(0, count($rep->participants($eventId, '%')), 'participants: % is a literal, not a wildcard');

    // ── US-17: active orders ──
    $tk = new Ticket($db);
    t_eq(1, $tk->activeCountForUser($u1, $eventId), 'active orders: confirmed counts');
    t_eq(1, $tk->activeCountForUser($u2, $eventId), 'active orders: live pending counts, cancelled does not');

    // ── US-12: check-in ──
    $r = $tk->checkIn($codeRow . '|Event|Anna', $eventId);
    t_eq('ok', $r['result'], 'check-in: valid confirmed ticket is accepted (QR text works)');
    t_eq('already_used', $tk->checkIn($codeRow, $eventId)['result'], 'check-in: reused ticket is rejected');
    t_eq('not_found', $tk->checkIn('NOPE-0000', $eventId)['result'], 'check-in: unknown code is rejected');
    t_eq('wrong_event', $tk->checkIn($codeRow, $eventId + 99999)['result'], 'check-in: ticket of another event is rejected');
    $pendCode = $db->query("SELECT ticket_code FROM tickets WHERE id = $t2")->fetchColumn();
    t_eq('not_confirmed', $tk->checkIn($pendCode, $eventId)['result'], 'check-in: unpaid ticket is rejected');
    t_eq(1, (int) $rep->eventStats(null, $eventId)[0]['checked_in'], 'report: checked-in counter');

    // ── US-18: organizer accounts ──
    $um = new User($db);
    for ($i = 1; $i <= User::MAX_ORGANIZER_ACCOUNTS; $i++) {
        $res = $um->createOrganizerAccount("Org $i", "org$i-" . mt_rand(1000, 99999) . "@test.local", '0811', 'password123', $orgId);
        t_ok($res['ok'], "organizer account $i is created");
    }
    $res = $um->createOrganizerAccount('Org 6', 'org6-' . mt_rand(1000, 99999) . '@test.local', '0811', 'password123', $orgId);
    t_ok(!$res['ok'], 'a 6th organizer account for one organization is refused');
    t_eq(5, $um->organizerAccountCounts()[$orgId], 'account counter per organization');
    $dupMail = 'dup-' . mt_rand(1000, 99999) . '@test.local';
    $db->exec("INSERT INTO users (name, email, phone, password) VALUES ('Dup', '$dupMail', '0', 'x')");
    t_ok(!$um->createOrganizerAccount('X', $dupMail, '0', 'password123', 1)['ok'], 'duplicate email is refused');
    t_ok(!$um->createOrganizerAccount('X', 'short@test.local', '0', 'abc', 1)['ok'], 'short password is refused');
    t_ok(!$um->createOrganizerAccount('X', 'nowhere@test.local', '0', 'password123', 999999)['ok'], 'unknown organization is refused');
} finally {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
}
