<section>
  <p class="eyebrow">Prototype only</p>
  <h1>Email outbox</h1>
  <p>The prototype doesn't send email. This page shows the 50 most recent messages it would have sent, newest first.</p>
  <?php if (!$mails): ?><p class="card">No emails yet.</p><?php endif; ?>
  <?php foreach ($mails as $m): ?>
  <article class="card mail">
    <h2><?= h($m['subject']) ?></h2>
    <p class="meta">To <?= h($m['to']) ?> · <?= h(fmt_time($m['at'])) ?></p>
    <div class="mail-body"><?= preg_replace('#(https?://[^\s<]+)#', '<a href="$1">$1</a>', nl2br(h($m['body']))) ?></div>
  </article>
  <?php endforeach; ?>
</section>
