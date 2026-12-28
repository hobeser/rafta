<form class="card narrow" method="post"><?= csrf_field() ?>
<h1><?= te('setup_title') ?></h1><p><?= te('setup_intro') ?></p>
<?php if ($code !== null): ?><label><?= te('setup_code') ?><input name="code" required autocomplete="off"><small><?= te('setup_code_hint') ?></small></label><?php endif ?>
<label><?= te('store_name') ?><input name="store" required maxlength="80"></label>
<label><?= te('branches') ?><textarea name="branches" rows="3" required><?= te('branch_example') ?></textarea><small><?= te('branches_hint') ?></small></label>
<label><?= te('currency') ?><select name="currency"><?php foreach (CURRENCIES as $k => $s): ?><option value="<?= $k ?>"><?= "$k $s" ?></option><?php endforeach ?></select></label>
<label><?= te('username') ?><input name="username" required autocomplete="username" autocapitalize="none"></label>
<label><?= te('password') ?><input name="password" type="password" minlength="8" required autocomplete="new-password"><small><?= te('password_hint') ?></small></label>
<button><?= te('create') ?></button></form>
