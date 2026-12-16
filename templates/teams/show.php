<?php $staff = $access === 'staff'; ?>
<div class="course-head">
  <p class="eyebrow"><a href="<?= h(url('courses/' . $course['id'])) ?>"><?= h($course['code']) ?></a> · Team</p>
  <h1><?= h($team['name']) ?></h1>
  <?php if ($access === 'read'): ?><p class="notice">You were on this team earlier. You can read the work you helped submit, but you can't add to it.</p><?php endif; ?>
  <?php if ($team['archived_at']): ?><p class="notice">This team has been removed. Its past work is kept.</p><?php endif; ?>
</div>

<div class="two-col">
<section class="card" aria-labelledby="folders-h">
  <h2 id="folders-h">Project folders</h2>
  <?php if (!$projects): ?><p>No projects yet.</p><?php endif; ?>
  <ul class="folder-list">
    <?php foreach ($projects as $p): ?>
    <li>
      <a href="<?= h(url('teams/' . $team['id'] . '/projects/' . $p['id'])) ?>"><?= h($p['title']) ?></a>
      <?= $p['status'] ? status_badge($p['status']) : '<span class="badge">Not started</span>' ?>
      <?php if ($p['rev']): ?><span class="meta">Latest: Rev <?= h($p['rev']) ?></span><?php endif; ?>
      <?php if ($p['due_at']): ?><span class="meta">Due <?= h(fmt_time($p['due_at'])) ?></span><?php endif; ?>
    </li>
    <?php endforeach; ?>
  </ul>
</section>

<section class="card" aria-labelledby="members-h">
  <h2 id="members-h">Members</h2>
  <ul class="plain">
    <?php foreach ($members as $m): ?><li><?= h($m['full_name']) ?><?= $m['section_label'] ? ' <span class="meta">· Section ' . h($m['section_label']) . '</span>' : '' ?></li><?php endforeach; ?>
    <?php if (!$members): ?><li>No current members.</li><?php endif; ?>
  </ul>
</section>
</div>

<div class="two-col">
<section class="card" aria-labelledby="msg-h">
  <h2 id="msg-h">Messages</h2>
  <?php if ($staff && !$course['archived_at']): ?>
  <form method="post" action="<?= h(url('courses/' . $course['id'] . '/messages')) ?>" class="stack">
    <?= csrf_field() ?>
    <input type="hidden" name="target" value="team:<?= (int)$team['id'] ?>">
    <input type="hidden" name="back" value="team"><input type="hidden" name="team_id" value="<?= (int)$team['id'] ?>">
    <div class="field"><label for="msg-body">Message to <?= h($team['name']) ?></label><textarea id="msg-body" name="body" rows="3" required></textarea></div>
    <div class="actions"><button class="btn small" type="submit">Send to team</button></div>
  </form>
  <?php endif; ?>
  <?php require ROOT . '/templates/_messages.php'; ?>
</section>

<section class="card" aria-labelledby="act-h">
  <h2 id="act-h">Activity</h2>
  <?php if (!$activity): ?><p>Nothing yet.</p><?php endif; ?>
  <ul class="plain activity">
    <?php foreach ($activity as $a): ?>
    <li><span class="meta"><?= h(fmt_time($a['at'])) ?></span><br>
      <?= h($a['who']) ?> <?= $a['kind'] === 'submitted' ? 'submitted' : 'released a review of' ?>
      <a href="<?= h(url('submissions/' . $a['sid'])) ?>"><?= h($a['title']) ?>, Rev <?= h($a['rev']) ?></a></li>
    <?php endforeach; ?>
  </ul>
</section>
</div>
