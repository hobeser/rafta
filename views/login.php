<form class="card narrow" method="post" action="<?= h(url('login')) ?>"><?= csrf_field() ?>
<h1><?= te('login') ?></h1>
<label><?= te('username') ?><input name="username" required autofocus autocomplete="username" autocapitalize="none"></label>
<label><?= te('password') ?><input name="password" type="password" required autocomplete="current-password"></label>
<button><?= te('login') ?></button></form>
