<div class="head"><h1><?= $pr ? h($pr['name']) : te('new_product') ?></h1></div>
<?php if (is_admin()): ?><div class="cols"><form class="card" method="post"><?= csrf_field() ?><input type="hidden" name="do" value="save">
<label><?= te('name') ?><input name="name" required maxlength="200" value="<?= h($pr['name'] ?? '') ?>"<?= $pr ? '' : ' autofocus' ?>></label>
<label><?= te('barcode') ?><input name="barcode" maxlength="64" value="<?= h($pr['barcode'] ?? '') ?>" autocomplete="off"></label>
<label><?= te('category') ?><input name="category" maxlength="100" list="cats" value="<?= h($pr['category'] ?? '') ?>"></label><datalist id="cats"><?php foreach ($cats as $c): ?><option value="<?= h($c['name']) ?>"><?php endforeach ?></datalist>
<div class="pair"><label><?= te('price') ?><input name="price" inputmode="decimal" required value="<?= $pr ? h(money_plain($pr['price'])) : '' ?>"></label><label><?= te('cost') ?><input name="cost" inputmode="decimal" value="<?= $pr ? h(money_plain($pr['cost'])) : '' ?>"></label></div>
<label><?= te('vat_rate') ?><input name="vat_rate" inputmode="decimal" maxlength="8" value="<?= h(rate_plain($pr['vat_rate'] ?? null)) ?>"><small><?= te('vat_hint') ?></small></label>
<label><?= te('low_stock') ?><input name="low_stock" inputmode="numeric" value="<?= (int)($pr['low_stock'] ?? 0) ?>"><small><?= te('low_stock_hint') ?></small></label>
<?php if (!$pr): ?><fieldset><legend><?= te('opening_stock') ?></legend><?php foreach (branches() as $x): ?><label><?= h($x['name']) ?><input name="stock[<?= (int)$x['id'] ?>]" inputmode="numeric" placeholder="0"></label><?php endforeach ?></fieldset><?php endif ?>
<button><?= te('save') ?></button></form><?php endif ?>
<?php if ($pr): ?><div><section class="card"><h2><?= te('stock') ?></h2><table><?php foreach (branches() as $x): ?><tr><td><?= h($x['name']) ?></td><td class="num"><strong><?= $st[$x['id']] ?? 0 ?></strong></td></tr><?php endforeach ?></table></section>
<?php if (is_admin()): ?><form class="card" method="post"><?= csrf_field() ?><input type="hidden" name="do" value="count"><h2><?= te('count_title') ?></h2><p><?= te('count_hint') ?></p>
<div class="pair"><label><?= te('branch') ?><select name="branch"><?= options(branches(), branch()) ?></select></label><label><?= te('counted') ?><input name="qty" inputmode="numeric" required></label></div>
<label><?= te('note') ?><input name="note" maxlength="200"></label><button class="alt"><?= te('save') ?></button></form>
<form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="delete"><button class="link bad" data-confirm="<?= te('delete_confirm') ?>"><?= te('delete') ?></button></form><?php endif ?></div><?php endif ?>
<?php if (is_admin()): ?></div><?php endif ?>
<?php if ($pr): ?><h2><?= te('history') ?></h2><?php if (!$moves): ?><p class="empty"><?= te('no_history') ?></p><?php else: ?>
<div class="scroll"><table><tr><th><?= te('date') ?></th><th><?= te('branch') ?></th><th class="num"><?= te('change') ?></th><th><?= te('reason') ?></th><th><?= te('user') ?></th></tr>
<?php foreach ($moves as $m): ?><tr><td><?= h(substr($m['created_at'], 0, 16)) ?></td><td><?= h($m['branch']) ?></td><td class="num"><?= $m['delta'] > 0 ? '+' : '' ?><?= (int)$m['delta'] ?></td><td><?= te('r_' . $m['reason']) ?> <small><?= h($m['note']) ?></small></td><td><?= h($m['username']) ?></td></tr><?php endforeach ?></table></div><?php endif; endif ?>
