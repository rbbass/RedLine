<section class="hero narrow">
  <p class="eyebrow">Error <?= h($code) ?></p>
  <h1><?= h($title) ?></h1>
  <?php if ($message): ?><p><?= h($message) ?></p><?php endif; ?>
  <p><a class="btn ghost" href="<?= h(url(Auth::user() ? 'dashboard' : '')) ?>">Go to <?= Auth::user() ? 'your dashboard' : 'the home page' ?></a></p>
</section>
