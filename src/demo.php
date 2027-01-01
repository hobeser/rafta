<?php
declare(strict_types=1);
// CLI-only sample shop. Never point this at an existing database.
require_once __DIR__ . '/core.php';
require_once __DIR__ . '/stock.php';
require_once __DIR__ . '/web.php';

/** Seed a fresh database using fictional accounts, products, sales and transfers. */
function seed_demo(string $path): array {
    if (file_exists($path) || is_link($path)) throw new RuntimeException('Demo database must not already exist.');
    db($path);
    lang('en');
    date_default_timezone_set('Europe/Istanbul');
    $adminPassword = bin2hex(random_bytes(8));
    $staffPassword = bin2hex(random_bytes(8));
    q("INSERT INTO branches(name) VALUES('Demo Main Shop'),('Demo Second Shop')");
    set_setting('store', 'Rafta Demo (sample data)');
    set_setting('currency', 'TRY');
    set_setting('timezone', 'Europe/Istanbul');
    set_setting('lang', 'en');
    save_user(null, 'demo-admin', $adminPassword, 'admin', null);
    save_user(null, 'demo-staff', $staffPassword, 'staff', 2);
    $admin = (int)val("SELECT id FROM users WHERE username='demo-admin'");
    $staff = (int)val("SELECT id FROM users WHERE username='demo-staff'");
    import_products(ROOT . '/examples/products.csv', 1, $admin);
    $notebook = (int)val("SELECT id FROM products WHERE barcode='8690000000000'");
    $pencil = (int)val("SELECT id FROM products WHERE barcode='8690000000002'");
    $pen = (int)val("SELECT id FROM products WHERE barcode='8690000000003'");
    count_stock($notebook, 2, 10, $admin, 'Sample stock');
    count_stock($pencil, 2, 30, $admin, 'Sample stock');
    make_sale(bin2hex(random_bytes(16)), 1, $admin, [[$notebook, 2], [$pen, 1]], 0, 0);
    make_sale(bin2hex(random_bytes(16)), 2, $staff, [[$pencil, 3]], 0, 375);
    $transfer = request_transfer($notebook, 1, 2, 4, $admin);
    decide_transfer($transfer, true, $admin);
    request_transfer($pencil, 1, 2, 5, $staff);
    return ['admin' => $adminPassword, 'staff' => $staffPassword];
}
