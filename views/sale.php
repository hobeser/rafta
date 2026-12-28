<section class="card narrow receipt"><h1><?= h(setting('store')) ?></h1><p><?= h($s['branch']) ?><br><?= h(substr($s['created_at'], 0, 16)) ?> · <?= te('no') ?> <?= (int)$s['id'] ?> · <?= h($s['username']) ?></p>
<?php if ($s['voided_at']): ?><p class="flash err"><?= te('voided_by', ['user' => $s['voider'], 'date' => substr($s['voided_at'], 0, 16)]) ?></p><?php endif ?>
<table><?php foreach ($items as $i): ?><tr><td><?= h($i['name']) ?><small><?= (int)$i['qty'] ?> × <?= h(money($i['price'])) ?></small></td><td class="num"><?= h(money($i['qty'] * $i['price'])) ?></td></tr><?php endforeach ?></table>
<?php if ($s['discount']): ?><p class="line"><span><?= te('subtotal') ?></span><span><?= h(money($s['subtotal'])) ?></span></p><p class="line"><span><?= te('discount') ?></span><span><?= h(money(-$s['discount'])) ?></span></p><?php endif ?>
<p class="line total"><span><?= te('total') ?></span><strong><?= h(money($s['total'])) ?></strong></p>
<?php foreach (['cash', 'card'] as $k) if ($s[$k]): ?><p class="line"><span><?= te($k) ?></span><span><?= h(money($s[$k])) ?></span></p><?php endif ?>
<small><?= te('not_fiscal') ?></small></section>
<div class="row center noprint"><a class="btn" href="<?= h(url('till')) ?>"><?= te('new_sale') ?></a><button class="alt" type="button" data-print><?= te('print') ?></button>
<?php if (is_admin() && !$s['voided_at']): ?><form method="post"><?= csrf_field() ?><button class="link bad" data-confirm="<?= te('void_confirm') ?>"><?= te('void') ?></button></form><?php endif ?></div>
