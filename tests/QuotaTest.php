<?php
// Category quota and 24-hour expiry (US-04, US-06). Needs the database.
// Everything runs inside one transaction that is rolled back, so no data is left behind.
require_once __DIR__ . '/../models/Ticket.php';
require_once __DIR__ . '/../models/TicketCategory.php';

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
    t_skip('database not reachable, quota tests skipped');
    return;
}

$db->beginTransaction();
try {
    $eventId = (int) $db->query("SELECT id FROM events ORDER BY id LIMIT 1")->fetchColumn();
    $userId  = (int) $db->query("SELECT id FROM users ORDER BY id LIMIT 1")->fetchColumn();
    t_ok($eventId > 0 && $userId > 0, 'seed data exists (an event and a user)');

    $mkCat = function (int $quota, int $sold) use ($db, $eventId): int {
        $st = $db->prepare("INSERT INTO ticket_categories (event_id, name, price, quota, sold) VALUES (?, 'TEST', 10000, ?, ?)");
        $st->execute([$eventId, $quota, $sold]);
        return (int) $db->lastInsertId();
    };
    $mkTicket = function (int $cat, string $status, int $qty, ?string $expires) use ($db, $eventId, $userId): int {
        static $n = 0;
        $n++;
        $st = $db->prepare("INSERT INTO tickets (ticket_code, status, qty, event_id, user_id, category_id, expires_at) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $st->execute(['TST-' . $n . '-' . mt_rand(1000, 9999), $status, $qty, $eventId, $userId, $cat, $expires]);
        return (int) $db->lastInsertId();
    };
    $future = date('Y-m-d H:i:s', time() + 3600);
    $past   = date('Y-m-d H:i:s', time() - 3600);

    $cats = new TicketCategory($db);

    // available = quota - sold - held; held = confirmed + pending that is not expired
    $c1 = $mkCat(10, 1);
    $mkTicket($c1, 'confirmed', 1, null);
    $mkTicket($c1, 'pending',   1, $future);
    $mkTicket($c1, 'pending',   1, $past);     // expired: must not count
    $mkTicket($c1, 'cancelled', 1, null);      // cancelled: must not count
    t_eq(2, $cats->heldQty($c1), 'held counts confirmed + live pending only');
    $row = $db->query("SELECT * FROM ticket_categories WHERE id = $c1")->fetch(PDO::FETCH_ASSOC);
    t_eq(7, $cats->availableFor($row), 'available = 10 - 1 sold - 2 held');

    // quota never goes below 0
    $c2 = $mkCat(1, 0);
    $mkTicket($c2, 'confirmed', 3, null);
    $row2 = $db->query("SELECT * FROM ticket_categories WHERE id = $c2")->fetch(PDO::FETCH_ASSOC);
    t_eq(0, $cats->availableFor($row2), 'available never goes below 0');

    // lockForUpdate returns the row
    $locked = $cats->lockForUpdate($c1);
    t_eq($c1, (int) $locked['id'], 'lockForUpdate returns the category row');

    // 24h expiry: expired pending -> cancelled, payment -> failed; others untouched
    $c3 = $mkCat(10, 0);
    $tExpired = $mkTicket($c3, 'pending', 1, $past);
    $tLive    = $mkTicket($c3, 'pending', 1, $future);
    $tOld     = $mkTicket($c3, 'pending', 1, null);   // old order: never expires
    $db->prepare("INSERT INTO payments (amount, method, status, ticket_id) VALUES (10000, 'transfer', 'unpaid', ?)")->execute([$tExpired]);

    $ticket = new Ticket($db);
    $n = $ticket->expirePending();
    $status = function (int $id) use ($db) { return $db->query("SELECT status FROM tickets WHERE id = $id")->fetchColumn(); };
    t_ok($n >= 1, 'expirePending reports cancelled orders');
    t_eq('cancelled', $status($tExpired), 'expired pending order is cancelled');
    t_eq('pending',   $status($tLive),    'pending order inside 24h stays pending');
    t_eq('pending',   $status($tOld),     'old order with NULL expires_at never expires');
    t_eq('failed', $db->query("SELECT status FROM payments WHERE ticket_id = $tExpired")->fetchColumn(), 'payment of expired order is marked failed');
} finally {
    $db->rollBack();
}
