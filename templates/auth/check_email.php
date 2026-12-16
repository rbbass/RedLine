<section class="narrow">
  <p class="eyebrow">Almost done</p>
  <h1>Check your email</h1>
  <div class="card">
    <p>We sent a confirmation link to <strong><?= h($email) ?></strong>. Open it to finish creating your account.</p>
    <?php if (is_dev()): ?><p class="hint">Prototype: emails aren't sent. Read them in the <a href="<?= h(url('dev/outbox')) ?>">outbox</a>.</p><?php endif; ?>
  </div>
</section>
