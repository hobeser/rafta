<?php
declare(strict_types=1);
require __DIR__ . '/../src/demo.php';
function check(bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException("FAIL: $message");
    echo "PASS: $message\n";
}
$dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'rafta-demo-test-' . bin2hex(random_bytes(12));
mkdir($dir, 0700);
$original = $dir . DIRECTORY_SEPARATOR . 'existing.sqlite';
$demo = $dir . DIRECTORY_SEPARATOR . 'demo.sqlite';
try {
    db($original); set_setting('store', 'Untouched shop'); db(':memory:');
    putenv('RAFTA_DB=' . $original);
    $accounts = seed_demo($demo);
    check(setting('store') === 'Rafta Demo (sample data)', 'demo store is separate');
    check(count(rows('SELECT * FROM products')) === 8, 'eight fictional products loaded');
    check(count(rows('SELECT * FROM branches')) === 2, 'two fictional branches');
    check(count(rows('SELECT * FROM sales')) === 2, 'sample sales seeded');
    check(count(rows("SELECT * FROM transfers WHERE status='pending'")) === 1, 'pending transfer seeded');
    check(count(rows("SELECT * FROM transfers WHERE status='approved'")) === 1, 'approved transfer seeded');
    check(password_verify($accounts['admin'], (string)val("SELECT password FROM users WHERE username='demo-admin'")), 'random admin credential works');
    check(password_verify($accounts['staff'], (string)val("SELECT password FROM users WHERE username='demo-staff'")), 'random staff credential works');
    check($accounts['admin'] !== $accounts['staff'], 'credentials differ');
    try { seed_demo($demo); throw new LogicException('Existing database was accepted'); }
    catch (RuntimeException $e) { check($e->getMessage() === 'Demo database must not already exist.', 'existing database refused'); }
    db($original);
    check(setting('store') === 'Untouched shop' && count(rows('SELECT * FROM products')) === 0, 'original shop unchanged');
} finally {
    db(':memory:');
    putenv('RAFTA_DB');
    foreach ([$original, $demo] as $f) foreach ([$f, $f . '-wal', $f . '-shm'] as $file) if (is_file($file)) unlink($file);
    rmdir($dir);
}
