<div class="head"><h1><?= te('today') ?></h1><form><input type="hidden" name="p" value="home"><?php require __DIR__ . '/_branch.php' ?></form></div>
<dl class="stats">
<?php foreach (['revenue' => money($rep['total']), 'sales_count' => $rep['n'], 'cash' => money($rep['cash']), 'card' => money($rep['card'])] as $k => $v): ?><div><dt><?= te($k) ?></dt><dd><?= h($v) ?></dd></div><?php endforeach ?>
</dl>
<p class="row"><a class="btn" href="<?= h(url('till')) ?>"><?= te('new_sale') ?></a>
<?php if ($pending && is_admin()): ?><a class="btn alt" href="<?= h(url('transfers')) ?>"><?= te('pending_transfers', ['n' => $pending]) ?></a><?php endif ?></p>
<h2><?= te('low_title') ?></h2>
<?php if (!$low): ?><p class="empty"><?= te('low_none') ?></p><?php else: ?>
<div class="scroll"><table><tr><th><?= te('product') ?></th><th><?= te('branch') ?></th><th class="num"><?= te('stock') ?></th><th class="num"><?= te('low_stock') ?></th></tr>
<?php foreach ($low as $x): ?><tr><td><a href="<?= h(url('product', ['id' => $x['id']])) ?>"><?= h($x['name']) ?></a></td><td><?= h($x['branch']) ?></td><td class="num <?= $x['qty'] == 0 ? 'bad' : 'warn' ?>"><?= (int)$x['qty'] ?></td><td class="num"><?= (int)$x['low_stock'] ?></td></tr><?php endforeach ?></table></div>
<?php endif ?>
