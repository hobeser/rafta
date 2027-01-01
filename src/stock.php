<?php
declare(strict_types=1);
// Business rules. Every stock change goes through move_stock(), which also writes the history.

function move_stock(int $product, int $branch, int $delta, string $reason, ?int $user, string $note = ''): void {
    if ($delta === 0) return;
    q('INSERT OR IGNORE INTO stock(product_id,branch_id,qty) VALUES(?,?,0)', [$product, $branch]);
    $done = q('UPDATE stock SET qty=qty+? WHERE product_id=? AND branch_id=? AND qty+?>=0', [$delta, $product, $branch, $delta]);
    if ($done->rowCount() !== 1) {
        throw new UserError('err_stock', ['name' => val('SELECT name FROM products WHERE id=?', [$product]),
            'qty' => val('SELECT qty FROM stock WHERE product_id=? AND branch_id=?', [$product, $branch])]);
    }
    q('INSERT INTO movements(product_id,branch_id,delta,reason,note,user_id,created_at) VALUES(?,?,?,?,?,?,?)',
        [$product, $branch, $delta, $reason, $note, $user, now()]);
}

function save_product(?int $id, array $d): int {
    $name = trim((string)($d['name'] ?? ''));
    if ($name === '' || mb_strlen($name) > 200) throw new UserError('err_name');
    $barcode = trim((string)($d['barcode'] ?? '')) ?: null;
    if ($barcode !== null && !preg_match('/^[\x21-\x7e]{1,64}$/', $barcode)) throw new UserError('err_barcode');
    if ($barcode !== null && val('SELECT id FROM products WHERE barcode=? AND id<>?', [$barcode, $id ?? 0]))
        throw new UserError('err_barcode_taken', ['code' => $barcode]);
    $f = [$name, fold($name), $barcode, mb_substr(trim((string)($d['category'] ?? '')), 0, 100),
        parse_money((string)($d['price'] ?? '')), parse_money((string)($d['cost'] ?? '')), parse_qty(($d['low_stock'] ?? '') === '' ? 0 : $d['low_stock'], 0), parse_rate((string)($d['vat_rate'] ?? ''))];
    if ($id) {
        q('UPDATE products SET name=?,name_search=?,barcode=?,category=?,price=?,cost=?,low_stock=?,vat_rate=? WHERE id=?', [...$f, $id]);
        return $id;
    }
    q('INSERT INTO products(name,name_search,barcode,category,price,cost,low_stock,vat_rate,created_at) VALUES(?,?,?,?,?,?,?,?,?)', [...$f, now()]);
    return (int)db()->lastInsertId();
}

/** Sets a counted quantity; the difference is recorded as a movement. */
function count_stock(int $product, int $branch, int $qty, int $user, string $note = ''): void {
    tx(function () use ($product, $branch, $qty, $user, $note) {
        $have = (int)(val('SELECT qty FROM stock WHERE product_id=? AND branch_id=?', [$product, $branch]) ?? 0);
        move_stock($product, $branch, $qty - $have, 'count', $user, $note);
    });
}

/**
 * Records a sale. Prices come from the database, never from the browser.
 * $items: [[product_id, qty], ...]. $card: part paid by card, the rest is cash.
 * The same $token always returns the same sale, so a double click cannot sell twice.
 */
function make_sale(string $token, int $branch, int $user, array $items, int $discount, int $card): int {
    if (!preg_match('/^[a-f0-9]{32}$/', $token)) throw new UserError('err_form');
    return tx(function () use ($token, $branch, $user, $items, $discount, $card) {
        if ($old = row('SELECT id,user_id FROM sales WHERE token=?', [$token])) {
            if ((int)$old['user_id'] !== $user) throw new UserError('err_form');
            return (int)$old['id'];
        }
        $want = [];
        foreach ($items as $it) {
            if (!is_array($it) || count($it) < 2) throw new UserError('err_form');
            $pid = parse_qty($it[0]); $want[$pid] = ($want[$pid] ?? 0) + parse_qty($it[1]);
        }
        if (!$want) throw new UserError('err_cart_empty');
        $lines = []; $sub = 0;
        foreach ($want as $pid => $n) {
            $p = row('SELECT id,name,price,cost,vat_rate FROM products WHERE id=? AND active=1', [$pid]) ?? throw new UserError('err_product');
            $lines[] = [$p, $n]; $sub += $p['price'] * $n;
        }
        if ($discount < 0 || $discount > $sub) throw new UserError('err_discount');
        $total = $sub - $discount;
        if ($card < 0 || $card > $total) throw new UserError('err_card');
        q('INSERT INTO sales(token,branch_id,user_id,subtotal,discount,total,cash,card,created_at) VALUES(?,?,?,?,?,?,?,?,?)',
            [$token, $branch, $user, $sub, $discount, $total, $total - $card, $card, now()]);
        $sale = (int)db()->lastInsertId();
        foreach ($lines as [$p, $n]) {
            q('INSERT INTO sale_items(sale_id,product_id,name,qty,price,cost,vat_rate) VALUES(?,?,?,?,?,?,?)', [$sale, $p['id'], $p['name'], $n, $p['price'], $p['cost'], $p['vat_rate']]);
            move_stock((int)$p['id'], $branch, -$n, 'sale', $user, '#' . $sale);
        }
        // VAT is worked out on what was paid after the discount. Running totals keep each rate's lines equal to the VAT of their sum.
        $sum = [];
        foreach (sale_lines($sale) as $i) {
            $vat = 0; $rate = $i['vat_rate'];
            if ($rate !== null) { $was = $sum[$rate] ?? 0; $sum[$rate] = $was + $i['net']; $vat = vat_in($sum[$rate], $rate) - vat_in($was, $rate); }
            q('UPDATE sale_items SET paid=?,vat=? WHERE id=?', [$i['net'], $vat, $i['id']]);
        }
        return $sale;
    });
}

function void_sale(int $sale, int $user): void {
    tx(function () use ($sale, $user) {
        $s = row('SELECT * FROM sales WHERE id=?', [$sale]) ?? throw new UserError('err_not_found');
        if ($s['voided_at']) throw new UserError('err_voided');
        q('UPDATE sales SET voided_at=?,voided_by=? WHERE id=?', [now(), $user, $sale]);
        foreach (sale_lines($sale) as $i) // items that came back earlier are already in stock
            move_stock((int)$i['product_id'], (int)$s['branch_id'], $i['qty'] - $i['returned'], 'void', $user, '#' . $sale);
    });
}

/** Items of a sale with 'returned' (how many came back) and 'net' (what the customer paid for the line after the discount). */
function sale_lines(int $sale): array {
    $s = row('SELECT subtotal,total FROM sales WHERE id=?', [$sale]);
    $list = rows('SELECT i.*,(SELECT COALESCE(SUM(x.qty),0) FROM return_items x WHERE x.sale_item_id=i.id) returned FROM sale_items i WHERE i.sale_id=? ORDER BY i.id', [$sale]);
    $sub = $done = 0;
    foreach ($list as &$i) { // sharing the running total makes the lines add up to exactly what was paid
        $sub += $i['qty'] * $i['price']; $upto = share($s['total'], $sub, $s['subtotal']);
        $i['net'] = $upto - $done; $done = $upto;
    }
    return $list;
}
/**
 * Takes items back from a sale. $items: [sale_items.id => qty]. The refund is what was paid for them after the discount.
 * Like make_sale(), the same $token always returns the same record.
 */
function return_items(string $token, int $sale, int $user, array $items, string $method): int {
    if (!preg_match('/^[a-f0-9]{32}$/', $token) || !in_array($method, ['cash', 'card'], true)) throw new UserError('err_form');
    return tx(function () use ($token, $sale, $user, $items, $method) {
        if ($old = row('SELECT id,sale_id FROM returns WHERE token=?', [$token])) {
            if ((int)$old['sale_id'] !== $sale) throw new UserError('err_form');
            return (int)$old['id'];
        }
        $s = row('SELECT * FROM sales WHERE id=?', [$sale]) ?? throw new UserError('err_not_found');
        if ($s['voided_at']) throw new UserError('err_voided');
        $lines = array_column(sale_lines($sale), null, 'id'); $back = []; $total = 0;
        foreach ($items as $id => $n) {
            $n = $n === '' ? 0 : parse_qty($n, 0); if ($n === 0) continue;
            $i = $lines[$id] ?? throw new UserError('err_form');
            $left = $i['qty'] - $i['returned'];
            if ($n > $left) throw new UserError('err_return', ['name' => $i['name'], 'qty' => $left]);
            [$amount, $vat] = array_map(fn($v) => share($v, $i['returned'] + $n, $i['qty']) - share($v, $i['returned'], $i['qty']), [$i['net'], $i['vat']]);
            $back[] = [$i, $n, $amount, $vat]; $total += $amount;
        }
        if (!$back) throw new UserError('err_return_empty');
        q('INSERT INTO returns(token,sale_id,user_id,total,method,created_at) VALUES(?,?,?,?,?,?)', [$token, $sale, $user, $total, $method, now()]);
        $ret = (int)db()->lastInsertId();
        foreach ($back as [$i, $n, $amount, $vat]) {
            q('INSERT INTO return_items(return_id,sale_item_id,qty,amount,vat) VALUES(?,?,?,?,?)', [$ret, $i['id'], $n, $amount, $vat]);
            move_stock((int)$i['product_id'], (int)$s['branch_id'], $n, 'return', $user, '#' . $sale);
        }
        return $ret;
    });
}

function request_transfer(int $product, int $from, int $to, int $qty, int $user): int {
    if ($from === $to) throw new UserError('err_same_branch');
    foreach ([$from, $to] as $b) if (!val('SELECT 1 FROM branches WHERE id=? AND active=1', [$b])) throw new UserError('err_branch');
    if (!val('SELECT 1 FROM products WHERE id=? AND active=1', [$product])) throw new UserError('err_product');
    q('INSERT INTO transfers(product_id,from_branch,to_branch,qty,user_id,created_at) VALUES(?,?,?,?,?,?)', [$product, $from, $to, $qty, $user, now()]);
    return (int)db()->lastInsertId();
}
function decide_transfer(int $id, bool $approve, int $user): void {
    tx(function () use ($id, $approve, $user) {
        $x = row('SELECT * FROM transfers WHERE id=?', [$id]) ?? throw new UserError('err_not_found');
        if ($x['status'] !== 'pending') throw new UserError('err_decided');
        q('UPDATE transfers SET status=?,decided_by=?,decided_at=? WHERE id=?', [$approve ? 'approved' : 'rejected', $user, now(), $id]);
        if ($approve) {
            move_stock((int)$x['product_id'], (int)$x['from_branch'], -(int)$x['qty'], 'transfer', $user, 'T' . $id);
            move_stock((int)$x['product_id'], (int)$x['to_branch'], (int)$x['qty'], 'transfer', $user, 'T' . $id);
        }
    });
}

/** @return array{0:string,1:array} SQL filter and arguments for a date range and optional branch. $t: s for the day of the sale, r for the day of the return */
function sale_filter(string $from, string $to, ?int $branch, string $t = 's'): array {
    $w = "$t.created_at>=? AND $t.created_at<=?"; $a = [$from . ' 00:00:00', $to . ' 23:59:59'];
    if ($branch) { $w .= ' AND s.branch_id=?'; $a[] = $branch; }
    return [$w, $a];
}
/** Shortcuts on the reports page: text key => first day. All of them end today, and weeks start on Monday. */
function report_ranges(string $today): array {
    return ['today' => $today, 'this_week' => date('Y-m-d', strtotime("$today monday this week")), 'this_month' => substr($today, 0, 8) . '01'];
}
/** Money that went back counts on the day of the return, so a day that is already closed never changes. */
function report(string $from, string $to, ?int $branch): array {
    [$w, $a] = sale_filter($from, $to, $branch); $w .= ' AND s.voided_at IS NULL';
    [$rw, $ra] = sale_filter($from, $to, $branch, 'r'); $rw .= ' AND s.voided_at IS NULL'; $both = [...$a, ...$ra];
    // Sales and returns as one list of signed amounts.
    $money = "SELECT substr(s.created_at,1,10) day,1 n,s.total,s.cash,s.card,s.discount,0 returned FROM sales s WHERE $w
        UNION ALL SELECT substr(r.created_at,1,10),0,-r.total,CASE r.method WHEN 'cash' THEN -r.total ELSE 0 END,CASE r.method WHEN 'card' THEN -r.total ELSE 0 END,0,r.total FROM returns r JOIN sales s ON s.id=r.sale_id WHERE $rw";
    $goods = "SELECT i.product_id,i.name,i.qty,i.price,i.cost FROM sale_items i JOIN sales s ON s.id=i.sale_id WHERE $w
        UNION ALL SELECT i.product_id,i.name,-x.qty,i.price,i.cost FROM return_items x JOIN returns r ON r.id=x.return_id JOIN sale_items i ON i.id=x.sale_item_id JOIN sales s ON s.id=r.sale_id WHERE $rw";
    $vat = "SELECT i.vat_rate rate,i.paid gross,i.vat FROM sale_items i JOIN sales s ON s.id=i.sale_id WHERE $w AND i.vat_rate IS NOT NULL
        UNION ALL SELECT i.vat_rate,-x.amount,-x.vat FROM return_items x JOIN returns r ON r.id=x.return_id JOIN sale_items i ON i.id=x.sale_item_id JOIN sales s ON s.id=r.sale_id WHERE $rw AND i.vat_rate IS NOT NULL";
    $sum = row('SELECT ' . implode(',', array_map(fn($k) => "COALESCE(SUM($k),0) $k", ['n', 'total', 'cash', 'card', 'discount', 'returned'])) . " FROM ($money)", $both);
    $sum['cost'] = (int)val("SELECT COALESCE(SUM(qty*cost),0) FROM ($goods)", $both);
    return ['sum' => $sum,
        'days' => rows("SELECT day, SUM(n) n, SUM(total) total, SUM(cash) cash, SUM(card) card FROM ($money) GROUP BY day ORDER BY day DESC", $both),
        'top' => rows("SELECT name, SUM(g.qty) qty, SUM(g.qty*price) total FROM ($goods) g GROUP BY product_id HAVING SUM(g.qty)>0 ORDER BY 2 DESC, 3 DESC LIMIT 10", $both),
        'vat' => rows("SELECT rate, SUM(gross) gross, SUM(vat) vat FROM ($vat) GROUP BY rate ORDER BY rate DESC", $both),
        'returns' => rows("SELECT r.*,b.name branch,u.username FROM returns r JOIN sales s ON s.id=r.sale_id JOIN branches b ON b.id=s.branch_id JOIN users u ON u.id=r.user_id WHERE $rw ORDER BY r.id DESC", $ra)];
}

/** Stops spreadsheet programs from running a cell as a formula. */
function csv_safe(mixed $v): string { $v = (string)$v; return $v !== '' && strpbrk($v[0], "=+-@\t\r") !== false && !is_numeric($v) ? "'" . $v : $v; }

/** Imports products. Existing barcodes are updated. All rows are saved, or none. @return array{0:int,1:int} */
function import_products(string $file, int $branch, int $user): array {
    $text = file_get_contents($file);
    if ($text === false || strlen($text) > 5_000_000) throw new UserError('err_file');
    if (!mb_check_encoding($text, 'UTF-8')) $text = mb_convert_encoding($text, 'UTF-8', 'ISO-8859-9');
    $text = preg_replace('/^\xEF\xBB\xBF/', '', $text);
    $first = strtok($text, "\n") ?: '';
    $sep = substr_count($first, ';') >= substr_count($first, ',') ? ';' : ',';
    $f = fopen('php://temp', 'r+'); fwrite($f, $text); rewind($f);
    $alias = ['name' => 'name', 'urun' => 'name', 'urun adi' => 'name', 'ad' => 'name', 'barcode' => 'barcode', 'barkod' => 'barcode',
        'category' => 'category', 'kategori' => 'category', 'price' => 'price', 'fiyat' => 'price', 'cost' => 'cost', 'maliyet' => 'cost',
        'stock' => 'stock', 'stok' => 'stock', 'low stock' => 'low_stock', 'low_stock' => 'low_stock', 'kritik stok' => 'low_stock',
        'vat' => 'vat_rate', 'vat rate' => 'vat_rate', 'kdv' => 'vat_rate', 'kdv orani' => 'vat_rate', 'mwst' => 'vat_rate', 'iva' => 'vat_rate', 'tva' => 'vat_rate'];
    // The headings of every language work too, so a file saved in one language can be read in another.
    foreach (array_keys(LANGS) as $l) {
        $texts = require ROOT . "/lang/$l.php";
        foreach (['name', 'barcode', 'category', 'price', 'cost', 'stock', 'low_stock', 'vat_rate'] as $k) $alias[fold($texts[$k])] ??= $k;
    }
    $head = array_map(fn($c) => $alias[fold(trim((string)$c))] ?? null, fgetcsv($f, null, $sep, '"', '') ?: []);
    if (!in_array('name', $head, true)) throw new UserError('err_csv_head');
    return tx(function () use ($f, $sep, $head, $branch, $user) {
        $new = $upd = 0; $line = 1;
        while (($r = fgetcsv($f, null, $sep, '"', '')) !== false) {
            $line++;
            if ($r === [null] || trim(implode('', $r)) === '') continue;
            $d = [];
            foreach ($head as $i => $k) if ($k) $d[$k] = preg_replace("/^'(?=[=+\-@])/", '', trim((string)($r[$i] ?? '')));
            try {
                $old = ($d['barcode'] ?? '') !== '' ? row('SELECT * FROM products WHERE barcode=?', [$d['barcode']]) : null;
                if ($old) foreach (['category', 'low_stock'] as $k) $d[$k] ??= $old[$k];
                if ($old) foreach (['price', 'cost'] as $k) $d[$k] ??= intdiv($old[$k], 100) . '.' . str_pad((string)($old[$k] % 100), 2, '0', STR_PAD_LEFT);
                if ($old) $d['vat_rate'] ??= rate_plain($old['vat_rate']);
                $id = save_product($old ? (int)$old['id'] : null, $d);
                $old ? $upd++ : $new++;
                if (($d['stock'] ?? '') !== '') {
                    $have = (int)(val('SELECT qty FROM stock WHERE product_id=? AND branch_id=?', [$id, $branch]) ?? 0);
                    move_stock($id, $branch, parse_qty($d['stock'], 0) - $have, 'import', $user);
                }
            } catch (UserError $e) { throw new UserError('err_csv_line', ['line' => $line, 'msg' => t($e->key, $e->params)]); }
        }
        return [$new, $upd];
    });
}
