<?php
/**
 * tiket.ku health check  (upload to the same folder as index.php, i.e. public/)
 * Open: http://tiketku.free.je/health.php   (adjust the path to where index.php lives)
 *
 * - No login needed, shows NO credentials or internal error text.
 * - HTTP 200 = healthy, HTTP 503 = something is wrong (monitoring tools treat 503 as DOWN).
 */
require_once __DIR__ . '/../config/database.php';

// Database::getConnection() echoes the error message when it fails; capture it so it never reaches the output.
ob_start();
$db = (new Database())->getConnection();
ob_end_clean();

$dbOk = false;
if ($db instanceof PDO) {
    try {
        $dbOk = ($db->query('SELECT 1')->fetchColumn() == 1);
    } catch (Throwable $e) {
        $dbOk = false;
    }
}

$uploadsOk = is_dir(__DIR__ . '/uploads/events')  && is_writable(__DIR__ . '/uploads/events')
          && is_dir(__DIR__ . '/uploads/proofs')  && is_writable(__DIR__ . '/uploads/proofs');

$healthy = $dbOk && $uploadsOk;

http_response_code($healthy ? 200 : 503);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

echo json_encode([
    'status'   => $healthy ? 'ok' : 'down',
    'database' => $dbOk ? 'ok' : 'fail',
    'uploads'  => $uploadsOk ? 'ok' : 'fail',
    'time'     => date('c'),
]);
