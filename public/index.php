<?php
declare(strict_types=1);
require __DIR__ . '/../src/core.php';
require __DIR__ . '/../src/stock.php';
require __DIR__ . '/../src/web.php';
ini_set('display_errors', '0');

$p = is_string($_GET['p'] ?? null) ? $_GET['p'] : 'home';
$isPost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
try {
    start_web();
    if ($isPost) check_csrf();

    if (!val('SELECT 1 FROM users LIMIT 1')) {
        $code = setup_code();
        if ($isPost) {
            if ($code !== null && !hash_equals($code, trim(post('code')))) throw new UserError('err_setup_code');
            tx(function () {
                if (val('SELECT 1 FROM users LIMIT 1')) throw new UserError('err_form');
                $names = array_values(array_unique(array_filter(array_map('trim', explode("\n", post('branches'))))));
                if (!$names) throw new UserError('err_branch');
                foreach ($names as $n) q('INSERT INTO branches(name) VALUES(?)', [mb_substr($n, 0, 80)]);
                set_setting('store', mb_substr(trim(post('store')) ?: 'Rafta', 0, 80));
                set_setting('currency', isset(CURRENCIES[post('currency')]) ? post('currency') : 'TRY');
                set_setting('lang', lang());
                save_user(null, trim(post('username')), post('password'), 'admin', null);
            });
            @unlink(ROOT . '/data/setup-code.txt');
            login(trim(post('username')), post('password'));
            flash('setup_done'); go('home');
        }
        render('setup', ['code' => $code]);
    }

    if ($p === 'login' && $isPost) { login(trim(post('username')), post('password')); go('home'); }
    if (!user()) render('login');
    if ($p === 'logout' && $isPost) { $_SESSION = []; session_destroy(); go('login'); }

    switch ($p) {
    case 'home':
        $b = list_branch(); $today = date('Y-m-d');
        render('home', ['rep' => report($today, $today, $b)['sum'], 'b' => $b,
            'pending' => (int)val("SELECT COUNT(*) FROM transfers WHERE status='pending'"),
            'low' => rows('SELECT p.id,p.name,p.low_stock,b.name branch,COALESCE(s.qty,0) qty FROM products p CROSS JOIN branches b LEFT JOIN stock s ON s.product_id=p.id AND s.branch_id=b.id
                WHERE p.active=1 AND b.active=1 AND p.low_stock>0 AND COALESCE(s.qty,0)<=p.low_stock' . ($b ? ' AND b.id=' . (int)$b : '') . ' ORDER BY qty,p.name LIMIT 50')]);

    case 'products':
        if ($isPost) {
            need_admin();
            if (post('do') === 'import') {
                $f = $_FILES['file'] ?? null;
                if (!$f || $f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) throw new UserError('err_file');
                if (!val('SELECT 1 FROM branches WHERE id=?', [(int)post('branch')])) throw new UserError('err_branch');
                [$n, $u] = import_products($f['tmp_name'], (int)post('branch'), uid());
                flash('imported', ['new' => $n, 'upd' => $u]);
            }
            go('products');
        }
        $s = trim(get('s')); $cat = get('cat');
        $w = 'p.active=1'; $a = [];
        foreach (preg_split('/\s+/', $s, -1, PREG_SPLIT_NO_EMPTY) as $x) { $w .= ' AND (instr(p.name_search,?)>0 OR p.barcode=? COLLATE NOCASE)'; array_push($a, fold($x), $x); }
        if ($cat !== '') { $w .= ' AND p.category=?'; $a[] = $cat; }
        $bs = branches();
        if (get('csv')) {
            $cost = is_admin();
            $d = rows("SELECT * FROM products p WHERE $w ORDER BY p.name_search", $a);
            $st = []; foreach (rows('SELECT * FROM stock') as $x) $st[$x['product_id']][$x['branch_id']] = $x['qty'];
            csv_out('products.csv', array_merge([t('name'), t('barcode'), t('category'), t('price')], $cost ? [t('cost')] : [], [t('low_stock'), t('vat_rate')], array_column($bs, 'name')),
                array_map(fn($r) => array_merge([$r['name'], $r['barcode'], $r['category'], money_plain($r['price'])], $cost ? [money_plain($r['cost'])] : [], [$r['low_stock'], rate_plain($r['vat_rate'])], array_map(fn($b) => $st[$r['id']][$b['id']] ?? 0, $bs)), $d));
        }
        $page = max(1, (int)get('page')); $n = (int)val("SELECT COUNT(*) FROM products p WHERE $w", $a);
        $list = rows("SELECT * FROM products p WHERE $w ORDER BY p.name_search LIMIT 50 OFFSET " . ($page - 1) * 50, $a);
        $st = [];
        if ($list) foreach (rows('SELECT * FROM stock WHERE product_id IN (' . implode(',', array_map('intval', array_column($list, 'id'))) . ')') as $x) $st[$x['product_id']][$x['branch_id']] = (int)$x['qty'];
        render('products', compact('list', 'st', 'bs', 'n', 'page', 'cat') + ['cats' => rows("SELECT DISTINCT category name FROM products WHERE active=1 AND category<>'' ORDER BY 1")]);

    case 'product':
        $id = (int)get('id') ?: null;
        $pr = $id ? (row('SELECT * FROM products WHERE id=? AND active=1', [$id]) ?? throw new UserError('err_not_found')) : null;
        if ($isPost) {
            need_admin();
            switch (post('do')) {
            case 'save':
                $id = tx(function () use ($id) {
                    $new = save_product($id, $_POST);
                    if (!$id) foreach ((array)($_POST['stock'] ?? []) as $b => $n)
                        if (trim((string)$n) !== '' && val('SELECT 1 FROM branches WHERE id=?', [(int)$b])) move_stock($new, (int)$b, parse_qty($n, 0), 'count', uid());
                    return $new;
                });
                flash('saved'); break;
            case 'count':
                if (!$id || !val('SELECT 1 FROM branches WHERE id=?', [(int)post('branch')])) throw new UserError('err_branch');
                count_stock($id, (int)post('branch'), parse_qty(post('qty'), 0), uid(), mb_substr(trim(post('note')), 0, 200)); flash('saved'); break;
            case 'delete':
                if ($id && (int)val('SELECT COALESCE(SUM(qty),0) FROM stock WHERE product_id=?', [$id]) > 0) throw new UserError('err_has_stock');
                q('UPDATE products SET active=0,barcode=NULL WHERE id=?', [$id]); flash('deleted'); go('products');
            }
            go('product', ['id' => $id]);
        }
        if (!$pr) need_admin();
        $st = []; if ($id) foreach (rows('SELECT * FROM stock WHERE product_id=?', [$id]) as $x) $st[$x['branch_id']] = (int)$x['qty'];
        render('product', ['pr' => $pr, 'st' => $st, 'cats' => rows("SELECT DISTINCT category name FROM products WHERE category<>'' ORDER BY 1"),
            'moves' => $id ? rows('SELECT m.*,b.name branch,u.username FROM movements m JOIN branches b ON b.id=m.branch_id LEFT JOIN users u ON u.id=m.user_id WHERE m.product_id=? ORDER BY m.id DESC LIMIT 50', [$id]) : []]);

    case 'find': // JSON for the till
        header('Content-Type: application/json; charset=utf-8');
        $s = trim(get('s')); $b = branch(); $r = [];
        $sel = 'SELECT p.id,p.name,p.barcode,p.price,COALESCE(k.qty,0) qty FROM products p LEFT JOIN stock k ON k.product_id=p.id AND k.branch_id=? WHERE p.active=1';
        if ($s !== '') $r = rows("$sel AND p.barcode=?", [$b, $s]);
        $exact = (bool)$r;
        if ($s !== '' && !$r) {
            $w = ''; $a = [$b];
            foreach (preg_split('/\s+/', fold($s), -1, PREG_SPLIT_NO_EMPTY) as $x) { $w .= ' AND instr(p.name_search,?)>0'; $a[] = $x; }
            $r = rows("$sel $w ORDER BY (COALESCE(k.qty,0)>0) DESC,p.name_search LIMIT 12", $a);
        }
        echo json_encode(['exact' => $exact, 'items' => $r], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR); exit;

    case 'till':
        $b = branch();
        if ($isPost) {
            $items = json_decode(post('items'), true, 4);
            if ((int)post('branch') !== $b) throw new UserError('err_branch_changed');
            $id = make_sale(post('token'), $b, uid(), is_array($items) ? $items : [], parse_money(post('discount')), parse_money(post('card')));
            flash('sold'); go('sale', ['id' => $id]);
        }
        render('till', ['b' => $b]);

    case 'sale':
        $s = row('SELECT s.*,b.name branch,u.username,v.username voider FROM sales s JOIN branches b ON b.id=s.branch_id JOIN users u ON u.id=s.user_id LEFT JOIN users v ON v.id=s.voided_by WHERE s.id=?', [(int)get('id')]);
        if (!$s || (!is_admin() && (int)$s['branch_id'] !== branch())) throw new UserError('err_not_found');
        if ($isPost) {
            need_admin();
            if (post('do') === 'return') { return_items(post('token'), (int)$s['id'], uid(), (array)($_POST['qty'] ?? []), post('method')); flash('returned_ok'); }
            else { void_sale((int)$s['id'], uid()); flash('voided_ok'); }
            go('sale', ['id' => $s['id']]);
        }
        render('sale', ['s' => $s, 'items' => sale_lines((int)$s['id']), 'returns' => rows('SELECT * FROM returns WHERE sale_id=? ORDER BY id', [$s['id']]),
            'back' => rows('SELECT x.*,i.name FROM return_items x JOIN sale_items i ON i.id=x.sale_item_id WHERE i.sale_id=? ORDER BY x.id', [$s['id']]),
            'vat' => rows('SELECT vat_rate rate,SUM(vat) vat FROM sale_items WHERE sale_id=? AND vat_rate IS NOT NULL GROUP BY vat_rate ORDER BY vat_rate DESC', [$s['id']])]);

    case 'transfers':
        if ($isPost) {
            if (post('do') === 'request') {
                $from = (int)post('from'); $to = (int)post('to');
                if (!is_admin() && $from !== branch() && $to !== branch()) throw new UserError('err_branch');
                $code = trim(post('product'));
                $pid = val('SELECT id FROM products WHERE active=1 AND barcode=?', [$code]) ?? val('SELECT id FROM products WHERE active=1 AND name_search=? ORDER BY name=? DESC,id LIMIT 1', [fold($code), $code]) ?? throw new UserError('err_product');
                request_transfer((int)$pid, $from, $to, parse_qty(post('qty')), uid()); flash('transfer_requested');
            } else { need_admin(); decide_transfer((int)post('id'), post('do') === 'approve', uid()); flash('saved'); }
            go('transfers');
        }
        $w = is_admin() ? '1=1' : '(t.from_branch=' . branch() . ' OR t.to_branch=' . branch() . ')';
        render('transfers', ['names' => rows('SELECT name FROM products WHERE active=1 ORDER BY name_search LIMIT 2000'),
            'list' => rows("SELECT t.*,p.name,f.name fb,o.name tb,u.username,COALESCE(k.qty,0) have FROM transfers t JOIN products p ON p.id=t.product_id JOIN branches f ON f.id=t.from_branch JOIN branches o ON o.id=t.to_branch JOIN users u ON u.id=t.user_id
                LEFT JOIN stock k ON k.product_id=t.product_id AND k.branch_id=t.from_branch WHERE $w ORDER BY (t.status='pending') DESC,t.id DESC LIMIT 100")]);

    case 'reports':
        $to = parse_date(get('to'), date('Y-m-d')); $from = parse_date(get('from'), date('Y-m-d', strtotime('-6 days')));
        if ($from > $to) [$from, $to] = [$to, $from];
        $b = list_branch(); [$w, $a] = sale_filter($from, $to, $b);
        $sales = "SELECT s.id,s.created_at,b.name branch,u.username,s.subtotal,s.discount,s.cash,s.card,s.total,s.voided_at,(SELECT COALESCE(SUM(r.total),0) FROM returns r WHERE r.sale_id=s.id) returned FROM sales s JOIN branches b ON b.id=s.branch_id JOIN users u ON u.id=s.user_id WHERE $w ORDER BY s.id DESC";
        if (get('csv')) csv_out("sales-$from-$to.csv", array_map('t', ['no', 'date', 'branch', 'user', 'subtotal', 'discount', 'cash', 'card', 'total', 'voided', 'returned']),
            array_map(function ($r) { foreach (['subtotal', 'discount', 'cash', 'card', 'total', 'returned'] as $k) $r[$k] = money_plain($r[$k]); return $r; }, rows($sales, $a)));
        render('reports', compact('from', 'to', 'b') + ['rep' => report($from, $to, $b), 'sales' => rows("$sales LIMIT 200", $a),
            'count' => (int)val("SELECT COUNT(*) FROM sales s WHERE $w", $a), 'ranges' => report_ranges(date('Y-m-d'))]);

    case 'settings':
        need_admin();
        if ($isPost) {
            switch (post('do')) {
            case 'backup':
                backup_download();
            case 'store':
                set_setting('store', mb_substr(trim(post('store')) ?: 'Rafta', 0, 80));
                if (isset(CURRENCIES[post('currency')])) set_setting('currency', post('currency'));
                if (in_array(post('timezone'), DateTimeZone::listIdentifiers(), true)) set_setting('timezone', post('timezone'));
                if (isset(LANGS[post('lang')])) set_setting('lang', post('lang')); break;
            case 'branch':
                $n = mb_substr(trim(post('name')), 0, 80); $bid = (int)post('id');
                if ($n === '' || val('SELECT 1 FROM branches WHERE name=? AND id<>?', [$n, $bid])) throw new UserError('err_branch_name');
                if (!$bid) { q('INSERT INTO branches(name) VALUES(?)', [$n]); break; }
                $on = post('active') === '1' ? 1 : 0;
                if (!$on && (int)val('SELECT COALESCE(SUM(qty),0) FROM stock WHERE branch_id=?', [$bid]) > 0) throw new UserError('err_branch_stock');
                if (!$on && (int)val('SELECT COUNT(*) FROM branches WHERE active=1 AND id<>?', [$bid]) === 0) throw new UserError('err_last_branch');
                if (!$on && val("SELECT 1 FROM users WHERE active=1 AND role='staff' AND branch_id=?", [$bid])) throw new UserError('err_branch_users');
                q('UPDATE branches SET name=?,active=? WHERE id=?', [$n, $on, $bid]); break;
            case 'user':
                $id = (int)post('id') ?: null; $role = post('role'); $on = $id === null || post('active') === '1';
                if ($id === uid() && ($role !== 'admin' || !$on)) throw new UserError('err_self');
                save_user($id, trim(post('username')), post('password'), $role, $role === 'staff' ? (int)post('branch') : null);
                if ($id) q('UPDATE users SET active=? WHERE id=?', [$on ? 1 : 0, $id]); break;
            }
            flash('saved'); go('settings');
        }
        render('settings', ['users' => rows('SELECT * FROM users ORDER BY active DESC,username')]);
    }
    http_response_code(404); throw new UserError('err_not_found');
} catch (UserError $e) {
    if ($p === 'find') { http_response_code(400); echo '{"items":[]}'; exit; }
    if ($isPost) {
        flash($e->key, $e->params, 'err');
        $back = parse_url($_SERVER['HTTP_REFERER'] ?? '', PHP_URL_QUERY);
        header('Location: index.php' . ($back ? '?' . $back : '')); exit;
    }
    if (http_response_code() === 200) http_response_code($e->key === 'err_admin' ? 403 : 404);
    render('error', ['msg' => t($e->key, $e->params)]);
} catch (Throwable $e) {
    error_log('Rafta: ' . $e);
    http_response_code(500); header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><meta charset="utf-8"><title>500</title><p>' . te('err_server') . '</p>';
}
