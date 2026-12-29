<?php $u = user(); $cur = in_array($p = $_GET['p'] ?? 'home', ['product'], true) ? 'products' : ($p === 'sale' ? 'reports' : $p); $q = $_GET; unset($q['lang']); $q = array_filter($q, 'is_string'); ?>
<!doctype html>
<html lang="<?= lang() ?>">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= h(setting('store', 'Rafta')) ?></title>
<link rel="icon" href="assets/icon.svg"><link rel="stylesheet" href="assets/style.css">
</head>
<body<?= $u ? '' : ' class="plain"' ?>>
<header>
  <a class="brand" href="index.php"><img src="assets/icon.svg" alt="" width="28" height="28"><?= h(setting('store', 'Rafta')) ?></a>
  <?php if ($u): ?><nav aria-label="<?= te('menu') ?>">
    <?php foreach (array_merge(['home', 'till', 'products', 'transfers', 'reports'], is_admin() ? ['settings'] : []) as $x): ?>
    <a href="<?= h(url($x)) ?>"<?= $cur === $x ? ' aria-current="page"' : '' ?>><?= te($x) ?></a>
    <?php endforeach ?></nav><?php endif ?>
  <div class="who">
    <details class="lang"><summary aria-label="<?= te('language') ?>: <?= LANGS[lang()] ?>"><?= LANGS[lang()] ?></summary><div>
      <?php foreach (LANGS as $k => $n): ?><a href="index.php?<?= h(http_build_query($q + ['lang' => $k])) ?>" lang="<?= $k ?>" hreflang="<?= $k ?>"<?= $k === lang() ? ' aria-current="true"' : '' ?>><?= $n ?></a><?php endforeach ?></div></details>
    <?php if ($u): ?><form method="post" action="<?= h(url('logout')) ?>"><?= csrf_field() ?><button class="link"><?= te('logout') ?> (<?= h($u['username']) ?>)</button></form><?php endif ?>
  </div>
</header>
<main>
<?php if ($flash): ?><p class="flash <?= h($flash[0]) ?>" role="status"<?= ($_GET['p'] ?? '') === 'sale' && $flash[0] === 'ok' ? ' data-clear-cart' : '' ?>><?= h($flash[1]) ?></p><?php endif ?>
<?= $content ?>
</main>
<script src="assets/app.js" defer></script>
</body></html>
