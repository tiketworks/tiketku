<?php
/**
 * Tiny test runner (no Composer needed).  Run:  php tests/run.php
 * Database tests need a MySQL/MariaDB with the tiketku schema loaded.
 * Settings come from DB_HOST, DB_NAME, DB_USER, DB_PASS (same as the app).
 * Set REQUIRE_DB=1 (CI does) to make a missing database a failure instead of a skip.
 */
$GLOBALS['t_pass'] = 0;
$GLOBALS['t_fail'] = 0;
$GLOBALS['t_skip'] = 0;

function t_ok(bool $cond, string $name): void {
    if ($cond) { $GLOBALS['t_pass']++; echo "  PASS  $name\n"; }
    else       { $GLOBALS['t_fail']++; echo "  FAIL  $name\n"; }
}
function t_eq($expected, $actual, string $name): void {
    $ok = ($expected === $actual);
    t_ok($ok, $ok ? $name : "$name (expected " . var_export($expected, true) . ", got " . var_export($actual, true) . ")");
}
function t_skip(string $name): void { $GLOBALS['t_skip']++; echo "  SKIP  $name\n"; }

foreach (['AuthTest.php', 'CategoryFormTest.php', 'QuotaTest.php', 'HelpersTest.php', 'Sprint3Test.php'] as $file) {
    echo "\n== $file ==\n";
    try {
        require __DIR__ . '/' . $file;
    } catch (Throwable $e) {
        $GLOBALS['t_fail']++;
        echo "  FAIL  $file crashed: " . $e->getMessage() . "\n";
    }
}

printf("\n%d passed, %d failed, %d skipped\n", $GLOBALS['t_pass'], $GLOBALS['t_fail'], $GLOBALS['t_skip']);
exit($GLOBALS['t_fail'] > 0 ? 1 : 0);
