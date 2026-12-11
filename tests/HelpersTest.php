<?php
// CSV export (US-13), email text (US-14) and QR text parsing (US-12). No database needed.
require_once __DIR__ . '/../helpers/Csv.php';
require_once __DIR__ . '/../helpers/Mailer.php';
require_once __DIR__ . '/../models/Ticket.php';
require_once __DIR__ . '/../models/Report.php';
require_once __DIR__ . '/../models/Event.php';

// CSV
t_eq('"Budi","Regular","Confirmed"' . "\r\n", Csv::line(['Budi', 'Regular', 'Confirmed']), 'csv line is quoted and ends with CRLF');
t_eq('"say ""hi"""', Csv::cell('say "hi"'), 'csv doubles quotes');
t_eq('"\'=HYPERLINK(1)"', Csv::cell('=HYPERLINK(1)'), 'csv neutralises formula injection');
t_eq("\xEF\xBB\xBF" . '"Name","Status"' . "\r\n" . '"A","B"' . "\r\n", Csv::build(['Name', 'Status'], [['A', 'B']]), 'csv file has BOM, header and rows');

// QR text
t_eq('PUFA-20260101-ABCD', Ticket::codeFromScan('PUFA-20260101-ABCD|Tech Conf|Budi'), 'QR text: code is the part before |');
t_eq('PUFA-20260101-ABCD', Ticket::codeFromScan("  PUFA-20260101-ABCD \n"), 'plain code is trimmed');

// Email
$msg = Mailer::buildConfirmation([
    'user_name' => "Budi\r\nBcc: x@y.z", 'event_name' => 'Tech Conf', 'event_date' => '2026-08-15 09:00:00',
    'venue' => 'Aula', 'category_name' => 'VIP', 'qty' => 2, 'ticket_code' => 'T-1',
]);
t_ok(strpos($msg['subject'], 'Tech Conf') !== false, 'email subject names the event');
t_ok(strpos($msg['subject'], "\n") === false, 'email subject has no line break');
t_ok(strpos($msg['body'], 'T-1') !== false && strpos($msg['body'], 'VIP') !== false, 'email body has code and category');
t_ok(strpos($msg['body'], "Hi Budi Bcc: x@y.z,") !== false, 'line breaks in a name cannot start a new header line');
t_ok(!Mailer::send('not-an-email', 's', 'b'), 'invalid address is refused without error');

// Ticket sales close when the event starts (fixed "now" = 2026-12-12 10:00 Jakarta)
$tzJ = new DateTimeZone('Asia/Jakarta');
$fixedNow = new DateTime('2026-12-12 10:00:00', $tzJ);
t_ok(Event::hasStarted('2026-10-20 18:00:00', $fixedNow), 'event in the past: sales closed');
t_ok(!Event::hasStarted('2026-12-24 18:00:00', $fixedNow), 'event in the future: sales open');
t_ok(!Event::hasStarted('2026-12-12 10:00:01', $fixedNow), 'one second before start: still open');
t_ok(Event::hasStarted('2026-12-12 10:00:00', $fixedNow), 'exactly at start time: closed');
t_ok(Event::hasStarted('2026-12-12 09:59:59', $fixedNow), 'one second after start: closed');
t_ok(Event::hasStarted(null, $fixedNow) && Event::hasStarted('', $fixedNow), 'missing date: closed');
t_ok(Event::hasStarted('not a date', $fixedNow), 'invalid date: closed');

// Report arithmetic
t_eq(7, Report::remaining(10, 2, 1), 'remaining = capacity - sold - pending');
t_eq(0, Report::remaining(5, 5, 3), 'remaining never below 0');
$sum = Report::summarizeByOrganization([
    ['organizer_id' => 1, 'organizer_name' => 'A', 'participants' => 2, 'sold' => 3, 'revenue' => '100', 'remaining' => 4],
    ['organizer_id' => 1, 'organizer_name' => 'A', 'participants' => 1, 'sold' => 1, 'revenue' => '50',  'remaining' => 6],
    ['organizer_id' => 2, 'organizer_name' => 'B', 'participants' => 0, 'sold' => 0, 'revenue' => '0',   'remaining' => 9],
]);
t_eq(2, count($sum), 'recap groups events per organization');
t_eq(150.0, $sum[0]['revenue'], 'recap adds income per organization');
t_eq(10, $sum[0]['remaining'], 'recap adds remaining quota per organization');
