<div class="head"><h1><?= te('till') ?></h1><form><input type="hidden" name="p" value="till">
<?php if (is_admin()): ?><label class="inline"><?= te('branch') ?><select name="branch" data-autosubmit><?= options(branches(), $b) ?></select></label><?php else: ?><strong><?= h(val('SELECT name FROM branches WHERE id=?', [$b])) ?></strong><?php endif ?></form></div>
<div id="till" class="cols" data-group="<?= NUMBERS[lang()][0] ?>" data-dec="<?= NUMBERS[lang()][1] ?>" data-branch="<?= $b ?>" data-cur="<?= h(CURRENCIES[setting('currency', 'TRY')]) ?>" data-text="<?= h(json_encode(array_map('t', ['no_stock' => 'no_stock', 'not_found' => 'not_found', 'offline' => 'offline', 'in_stock' => 'in_stock', 'less' => 'less', 'more' => 'more', 'change_due' => 'change_due', 'cash_short' => 'cash_short']), JSON_UNESCAPED_UNICODE)) ?>">
<section><label><?= te('search') ?><input id="search" type="search" autocomplete="off" placeholder="<?= te('till_ph') ?>" enterkeyhint="search"></label>
<p id="msg" class="bad" role="status"></p><div id="found"></div>
<h2><?= te('cart') ?></h2><p id="empty" class="empty"><?= te('cart_empty') ?></p><ul id="cart"></ul></section>
<form class="card pay" method="post"><?= csrf_field() ?><input type="hidden" name="token" value="<?= bin2hex(random_bytes(16)) ?>"><input type="hidden" name="branch" value="<?= $b ?>"><input type="hidden" name="items"><input type="hidden" name="card">
<p class="line"><span><?= te('subtotal') ?></span><span id="subtotal" class="num"></span></p>
<label><?= te('discount') ?><input id="discount" name="discount" inputmode="decimal" autocomplete="off" placeholder="0"></label>
<fieldset><legend><?= te('payment') ?></legend><div class="seg"><?php foreach (['cash', 'card', 'split'] as $i => $x): ?><label><input type="radio" name="pay" value="<?= $x ?>"<?= $i ? '' : ' checked' ?>><span><?= te($x) ?></span></label><?php endforeach ?></div></fieldset>
<div id="split" hidden><label><?= te('card_amount') ?><input id="card" inputmode="decimal" autocomplete="off"></label><p class="line"><span><?= te('cash_rest') ?></span><span id="cashpart" class="num"></span></p></div>
<div id="cashbox"><label><?= te('cash_given') ?><input id="given" inputmode="decimal" autocomplete="off"></label><p id="changeline" class="line change" role="status" hidden><span></span><strong class="num"></strong></p></div>
<p class="line total"><span><?= te('total') ?></span><strong id="total" class="num"></strong></p>
<button id="finish" disabled><?= te('finish') ?></button></form></div>
