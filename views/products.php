<?php $f = array_filter(['s' => get('s'), 'cat' => $cat]); ?>
<div class="head"><h1><?= te('products') ?> <small><?= $n ?></small></h1><p class="row"><?php if (is_admin()): ?><a class="btn" href="<?= h(url('product')) ?>"><?= te('new_product') ?></a><?php endif ?><a class="btn alt" href="<?= h(url('products', $f + ['csv' => 1])) ?>"><?= te('export') ?></a></p></div>
<form class="filters"><input type="hidden" name="p" value="products">
<label class="grow"><?= te('search') ?><input type="search" name="s" value="<?= h(get('s')) ?>" placeholder="<?= te('search_ph') ?>"></label>
<?php if ($cats): ?><label><?= te('category') ?><select name="cat" data-autosubmit><option value=""><?= te('all_categories') ?></option><?= options($cats, $cat, 'name') ?></select></label><?php endif ?>
<button class="alt"><?= te('search') ?></button></form>
<?php if (!$list): ?><p class="empty"><?= te($f ? 'no_results' : 'no_products') ?></p><?php else: ?>
<div class="scroll"><table><tr><th><?= te('name') ?></th><th><?= te('barcode') ?></th><th class="num"><?= te('price') ?></th><?php foreach ($bs as $x): ?><th class="num"><?= h($x['name']) ?></th><?php endforeach ?></tr>
<?php foreach ($list as $x): ?><tr><td><a href="<?= h(url('product', ['id' => $x['id']])) ?>"><?= h($x['name']) ?></a><small><?= h($x['category']) ?></small></td><td class="code"><?= h($x['barcode']) ?></td><td class="num"><?= h(money($x['price'])) ?></td>
<?php foreach ($bs as $y): $v = $st[$x['id']][$y['id']] ?? 0; ?><td class="num <?= $v === 0 ? ($x['low_stock'] > 0 && array_sum($st[$x['id']] ?? []) === 0 ? 'bad' : 'zero') : ($x['low_stock'] > 0 && $v <= $x['low_stock'] ? 'warn' : '') ?>"><?= $v ?></td><?php endforeach ?></tr><?php endforeach ?></table></div>
<?php if ($n > 50): ?><p class="row"><?php if ($page > 1): ?><a class="btn alt" href="<?= h(url('products', $f + ['page' => $page - 1])) ?>"><?= te('prev') ?></a><?php endif; if ($n > $page * 50): ?><a class="btn alt" href="<?= h(url('products', $f + ['page' => $page + 1])) ?>"><?= te('next') ?></a><?php endif ?></p><?php endif ?>
<?php endif ?>
<?php if (is_admin()): ?><details class="card"><summary><?= te('import') ?></summary><p><?= te('import_hint') ?></p>
<form method="post" enctype="multipart/form-data" class="filters"><?= csrf_field() ?><input type="hidden" name="do" value="import">
<label><?= te('file') ?><input type="file" name="file" accept=".csv,text/csv" required></label><label><?= te('branch') ?><select name="branch"><?= options($bs, branch()) ?></select></label><button><?= te('import') ?></button></form></details><?php endif ?>
