<?php
/** @var string $title @var string $content */
$me = Auth::user();
$isReviewerAnywhere = $me && Db::val("SELECT 1 FROM enrollments WHERE user_id = ? AND role IN ('instructor','ta') AND dropped_at IS NULL", [$me['id']]);
$wide = $wide ?? false;
$bodyClass = $bodyClass ?? '';
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($title) ?></title>
<link rel="icon" href="<?= h(url('images/redline.svg')) ?>" type="image/svg+xml">
<link rel="stylesheet" href="<?= h(url('css/app.css')) ?>">
<script type="module" src="<?= h(url('js/app.js')) ?>"></script>
</head>
<body class="<?= h($bodyClass) ?>">
<a class="skip" href="#main">Skip to main content</a>
<header class="site">
  <div class="wrap">
    <a class="brand" href="<?= h(url($me ? 'dashboard' : '')) ?>">
      <img src="<?= h(url('images/redline.svg')) ?>" alt="" width="40" height="40">
      <span><span class="brand-name">RedLine</span><span class="brand-sub">Portland State University</span></span>
    </a>
    <span class="dept">Maseeh College of Engineering &amp; Computer Science</span>
  </div>
  <?php if ($me): ?>
  <nav class="topnav" aria-label="Main">
    <div class="wrap">
      <ul>
        <li><a href="<?= h(url('dashboard')) ?>">Dashboard</a></li>
        <?php if ($isReviewerAnywhere): ?><li><a href="<?= h(url('reviews')) ?>">Review queue</a></li><?php endif; ?>
        <?php if ($me['is_admin']): ?><li><a href="<?= h(url('admin')) ?>">Admin</a></li><?php endif; ?>
        <?php if (is_dev()): ?><li><a href="<?= h(url('dev/outbox')) ?>">Outbox (dev)</a></li><?php endif; ?>
      </ul>
      <div class="who">
        <span><?= h($me['first_name'] . ' ' . $me['last_name']) ?></span>
        <form method="post" action="<?= h(url('logout')) ?>"><?= csrf_field() ?><button class="linklike" type="submit">Sign out</button></form>
      </div>
    </div>
  </nav>
  <?php endif; ?>
</header>
<main id="main" tabindex="-1" class="<?= $wide ? 'wrap wide' : 'wrap' ?>">
  <?php $flashes = flash(); if ($flashes): ?>
  <div class="flashes" role="status">
    <?php foreach ($flashes as [$type, $msg]): ?><p class="flash flash-<?= h($type) ?>"><?= h($msg) ?></p><?php endforeach; ?>
  </div>
  <?php endif; ?>
  <?= $content ?>
</main>
<footer class="site">
  <div class="wrap">
    <span>© Portland State University · For PSU use only</span>
    <span>RedLine prototype<?= is_dev() ? ' · <a href="' . h(url('dev/accounts')) . '">Demo accounts</a>' : '' ?></span>
  </div>
</footer>
<?php if (is_dev() && isset($_GET['a11y'])): ?><script src="<?= h(url('vendor/axe/axe.min.js')) ?>"></script><script src="<?= h(url('js/a11y-check.js')) ?>"></script><?php endif; ?>
</body>
</html>
