<?php
// Ticket category rows of the event form (BUG-01). No database needed.
require_once __DIR__ . '/../models/TicketCategory.php';

[$rows, $err] = TicketCategory::parseForm([
    'cat_id'    => ['0', '0', ''],
    'cat_name'  => ['Category A', 'Category B', ''],
    'cat_price' => ['0', '10000', ''],
    'cat_quota' => ['5', '5', ''],
]);
t_eq(null, $err, 'valid form has no error');
t_eq(2, count($rows), 'empty row is skipped');
t_eq(0.0, $rows[0]['price'], 'free category (price 0) is accepted');
t_eq(5, $rows[1]['quota'], 'quota is read as a whole number');

[, $err] = TicketCategory::parseForm(['cat_name' => ['X'], 'cat_price' => ['-1'], 'cat_quota' => ['3']]);
t_ok($err !== null, 'negative price is rejected');
[, $err] = TicketCategory::parseForm(['cat_name' => ['X'], 'cat_price' => ['5'], 'cat_quota' => ['abc']]);
t_ok($err !== null, 'non-numeric quota is rejected');
[, $err] = TicketCategory::parseForm(['cat_name' => ['X', 'x'], 'cat_price' => ['5', '5'], 'cat_quota' => ['1', '1']]);
t_ok($err !== null, 'duplicate category name is rejected');
[, $err] = TicketCategory::parseForm(['cat_name' => [''], 'cat_price' => ['5'], 'cat_quota' => ['1']]);
t_ok($err !== null, 'row without a name is rejected');
[$rows, $err] = TicketCategory::parseForm([]);
t_ok($err === null && $rows === [], 'no categories submitted is allowed');
