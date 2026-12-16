<?php /** @var array $messages */ ?>
<?php if (!$messages): ?><p>No messages yet.</p><?php else: ?>
<ul class="messages">
  <?php foreach ($messages as $m): ?>
  <li class="message">
    <p class="meta"><strong><?= h($m['first_name'] . ' ' . $m['last_name']) ?></strong> · <?= h(fmt_time($m['created_at'])) ?>
      · <?= $m['team_id'] ? 'To ' . h($m['team_name'] ?? 'your team') : ($m['section_id'] ? 'To a section' : 'To every team') ?></p>
    <p><?= nl2br(h($m['body'])) ?></p>
  </li>
  <?php endforeach; ?>
</ul>
<?php endif; ?>
