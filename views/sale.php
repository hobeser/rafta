<section class="card narrow receipt"><h1><?= h(setting('store')) ?></h1><p><?= h($s['branch']) ?><br><?= h(substr($s['created_at'], 0, 16)) ?> · <?= te('no') ?> <?= (int)$s['id'] ?> · <?= h($s['username']) ?></p>
<?php if ($s['voided_at']): ?><p class="flash err"><?= te('voided_by', ['user' => $s['voider'], 'date' => substr($s['voided_at'], 0, 16)]) ?></p><?php endif ?>
<table><?php foreach ($items as $i): ?><tr><td><?= h($i['name']) ?><small><?= (int)$i['qty'] ?> × <?= h(money($i['price'])) ?></small></td><td class="num"><?= h(money($i['qty'] * $i['price'])) ?></td></tr><?php endforeach ?></table>
<?php if ($s['discount']): ?><p class="line"><span><?= te('subtotal') ?></span><span><?= h(money($s['subtotal'])) ?></span></p><p class="line"><span><?= te('discount') ?></span><span><?= h(money(-$s['discount'])) ?></span></p><?php endif ?>
<p class="line total"><span><?= te('total') ?></span><strong><?= h(money($s['total'])) ?></strong></p>
<?php foreach (['cash', 'card'] as $k) if ($s[$k]): ?><p class="line"><span><?= te($k) ?></span><span><?= h(money($s[$k])) ?></span></p><?php endif ?>
<?php foreach ($returns as $r): ?><h2><?= te('returned') ?> <small><?= h(substr($r['created_at'], 0, 16)) ?></small></h2><table><?php foreach ($back as $x) if ($x['return_id'] === $r['id']): ?><tr><td><?= h($x['name']) ?><small><?= (int)$x['qty'] ?> ×</small></td><td class="num"><?= h(money(-$x['amount'])) ?></td></tr><?php endif ?></table>
<p class="line"><span><?= te('refund') ?> (<?= te($r['method']) ?>)</span><span><?= h(money(-$r['total'])) ?></span></p><?php endforeach ?>
<?php if ($returns): ?><p class="line total"><span><?= te('after_returns') ?></span><strong><?= h(money($s['total'] - array_sum(array_column($returns, 'total')))) ?></strong></p><?php endif ?>
<small><?= te('not_fiscal') ?></small></section>
<div class="row center noprint"><a class="btn" href="<?= h(url('till')) ?>"><?= te('new_sale') ?></a><button class="alt" type="button" data-print><?= te('print') ?></button>
<?php if (is_admin() && !$s['voided_at']): ?><form method="post"><?= csrf_field() ?><button class="link bad" data-confirm="<?= te('void_confirm') ?>"><?= te('void') ?></button></form><?php endif ?></div>
<?php $left = array_filter($items, fn($i) => $i['qty'] > $i['returned']); if (is_admin() && !$s['voided_at'] && $left): ?><details class="card narrow noprint"><summary><?= te('return_items') ?></summary>
<form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="return"><input type="hidden" name="token" value="<?= bin2hex(random_bytes(16)) ?>"><p><?= te('return_hint') ?></p>
<?php foreach ($left as $i): $max = $i['qty'] - $i['returned']; ?><label><?= h($i['name']) ?><small><?= te('return_max', ['qty' => $max]) ?></small><input type="number" name="qty[<?= (int)$i['id'] ?>]" min="0" max="<?= $max ?>" step="1" inputmode="numeric" placeholder="0"></label><?php endforeach ?>
<label><?= te('payment') ?><select name="method"><?php foreach (['cash', 'card'] as $k): ?><option value="<?= $k ?>"<?= $k === 'card' && $s['card'] > $s['cash'] ? ' selected' : '' ?>><?= te($k) ?></option><?php endforeach ?></select></label>
<button data-confirm="<?= te('return_confirm') ?>"><?= te('return_items') ?></button></form></details><?php endif ?>
