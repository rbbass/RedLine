<div class="course-head">
  <p class="eyebrow"><?= h($course['code']) ?> · <?= h($course['term']) ?><?= $course['archived_at'] ? ' · Archived' : '' ?></p>
  <h1><?= h($course['title']) ?></h1>
</div>

<section class="card" aria-labelledby="team-h">
  <h2 id="team-h">Your team</h2>
  <?php if (!$teams): ?><p>You're not on a team yet. Your instructor will add you to one.</p><?php endif; ?>
  <?php foreach ($teams as $t): ?>
    <p><a class="btn" href="<?= h(url('teams/' . $t['id'])) ?>">Open <?= h($t['name']) ?></a></p>
  <?php endforeach; ?>
  <?php if ($pastTeams): ?>
    <h3>Earlier teams</h3>
    <p class="hint">You can still read the work you submitted with these teams.</p>
    <ul class="plain"><?php foreach ($pastTeams as $t): ?><li><a href="<?= h(url('teams/' . $t['id'])) ?>"><?= h($t['name']) ?></a> (read-only)</li><?php endforeach; ?></ul>
  <?php endif; ?>
</section>

<section class="card" aria-labelledby="proj-h">
  <h2 id="proj-h">Projects</h2>
  <?php if (!$projects): ?><p>No projects yet.</p><?php endif; ?>
  <ul class="plain project-list">
  <?php foreach ($projects as $p): ?>
    <li><strong><?= h($p['title']) ?></strong><?php if ($p['due_at']): ?> <span class="meta">· Due <?= h(fmt_time($p['due_at'])) ?></span><?php endif; ?>
      <?php if ($p['instructions']): ?><p><?= nl2br(h($p['instructions'])) ?></p><?php endif; ?></li>
  <?php endforeach; ?>
  </ul>
</section>

<section class="card" aria-labelledby="msg-h">
  <h2 id="msg-h">Messages</h2>
  <?php require ROOT . '/templates/_messages.php'; ?>
</section>
