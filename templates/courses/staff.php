<?php
$active = '';
require __DIR__ . '/_nav.php';
$archived = (bool)$course['archived_at'];
$teamsList = Db::all('SELECT id, name FROM teams WHERE course_id = ? AND archived_at IS NULL ORDER BY name', [$course['id']]);
$sections = course_sections((int)$course['id']);
$messages = Db::all('SELECT m.*, u.first_name, u.last_name, t.name AS team_name FROM messages m JOIN users u ON u.id = m.author_id
                     LEFT JOIN teams t ON t.id = m.team_id WHERE m.course_id = ? ORDER BY m.id DESC LIMIT 10', [$course['id']]);
?>
<div class="counters">
  <div><b><?= $stats['students'] ?></b><span>students</span></div>
  <div><b><?= $stats['teams'] ?></b><span>teams</span></div>
  <div><b><?= $stats['unassigned'] ?></b><span>not on a team</span></div>
  <div><b><?= $stats['waiting'] ?></b><span>waiting for review</span></div>
</div>

<div class="two-col">
<section class="card" aria-labelledby="proj-h">
  <h2 id="proj-h">Projects</h2>
  <?php if (!$projects): ?><p>No projects yet. Each project gives every team a folder for its drawings.</p><?php endif; ?>
  <ul class="plain project-list">
    <?php foreach ($projects as $p): $docs = json_decode((string)$p['required_docs'], true) ?: []; ?>
    <li>
      <strong><?= h($p['title']) ?></strong>
      <?php if ($p['due_at']): ?><span class="meta">· Due <?= h(fmt_time($p['due_at'])) ?></span><?php endif; ?>
      <?php if ($p['instructions']): ?><p><?= nl2br(h($p['instructions'])) ?></p><?php endif; ?>
      <?php if ($docs): ?><p class="meta">Required: <?= h(implode(', ', $docs)) ?></p><?php endif; ?>
    </li>
    <?php endforeach; ?>
  </ul>
  <?php if (!$archived): ?>
  <details class="disclosure">
    <summary>Add a project</summary>
    <form method="post" action="<?= h(url('courses/' . $course['id'] . '/projects')) ?>" class="stack">
      <?= csrf_field() ?>
      <div class="field"><label for="p-title">Title</label><input id="p-title" name="title" required maxlength="120" placeholder="P1: Bracket Assembly"></div>
      <div class="field"><label for="p-due">Due (Pacific time)</label><input id="p-due" name="due_at" type="datetime-local"></div>
      <div class="field"><label for="p-instr">Instructions</label><textarea id="p-instr" name="instructions" rows="3"></textarea></div>
      <div class="field"><label for="p-docs">Required drawings</label><textarea id="p-docs" name="required_docs" rows="2" aria-describedby="p-docs-hint" placeholder="Assembly drawing&#10;Detail drawings&#10;BOM"></textarea>
        <p class="hint" id="p-docs-hint">One per line.</p></div>
      <div class="actions"><button class="btn" type="submit">Create project</button></div>
    </form>
  </details>
  <?php endif; ?>
</section>

<section class="card" aria-labelledby="staff-h">
  <h2 id="staff-h">Instructors and TAs</h2>
  <ul class="plain">
    <?php foreach ($staff as $s): ?>
    <li class="inline-forms"><?= h($s['full_name']) ?> <span class="meta">· <?= h(ROLE_LABELS[$s['role']]) ?> · <?= h($s['email']) ?><?= $s['uid'] ? '' : ' · no account yet' ?></span>
      <?php if ($s['role'] === 'ta' && $role !== 'ta' && !$archived): ?>
      <form method="post" action="<?= h(url('courses/' . $course['id'] . '/staff/' . $s['id'] . '/remove')) ?>" data-confirm="Remove <?= h($s['full_name']) ?> as a TA?"><?= csrf_field() ?><button class="linklike" type="submit">Remove<span class="sr-only"> <?= h($s['full_name']) ?></span></button></form>
      <?php endif; ?>
    </li>
    <?php endforeach; ?>
  </ul>
  <?php if ($role !== 'ta' && !$archived): ?>
  <form method="post" action="<?= h(url('courses/' . $course['id'] . '/staff')) ?>" class="inline-form">
    <?= csrf_field() ?>
    <label for="ta-email">Add a TA by email</label>
    <input id="ta-email" name="email" type="email" required placeholder="name@pdx.edu">
    <button class="btn small" type="submit">Add TA</button>
  </form>
  <?php endif; ?>
</section>
</div>

<section class="card" aria-labelledby="msg-h">
  <h2 id="msg-h">Messages to teams</h2>
  <?php if (!$archived): ?>
  <form method="post" action="<?= h(url('courses/' . $course['id'] . '/messages')) ?>" class="stack">
    <?= csrf_field() ?>
    <div class="field">
      <label for="msg-target">Send to</label>
      <select id="msg-target" name="target">
        <option value="all">Every team in the course</option>
        <?php foreach ($sections as $s): ?><option value="section:<?= (int)$s['id'] ?>">Section <?= h($s['label']) ?></option><?php endforeach; ?>
        <?php foreach ($teamsList as $t): ?><option value="team:<?= (int)$t['id'] ?>"><?= h($t['name']) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="field"><label for="msg-body">Message</label><textarea id="msg-body" name="body" rows="3" required aria-describedby="msg-hint"></textarea>
      <p class="hint" id="msg-hint">Students get an email with a link to read it in RedLine. The email doesn't include the message text.</p></div>
    <div class="actions"><button class="btn" type="submit">Send message</button></div>
  </form>
  <?php endif; ?>
  <h3>Recent messages</h3>
  <?php require ROOT . '/templates/_messages.php'; ?>
</section>

<?php if ($role !== 'ta'): ?>
<section class="card" aria-labelledby="adm-h">
  <h2 id="adm-h">Administrator access to this course</h2>
  <?php if (!$adminLog): ?><p>No administrator has opened this course's data.</p><?php else: ?>
  <div class="table-wrap"><table class="compact">
    <thead><tr><th scope="col">When</th><th scope="col">Administrator</th><th scope="col">What</th></tr></thead>
    <tbody><?php foreach ($adminLog as $l): ?>
      <tr><td><?= h(fmt_time($l['created_at'])) ?></td><td><?= h($l['first_name'] . ' ' . $l['last_name']) ?></td>
      <td><?= $l['action'] === 'admin_access_opened' ? 'Opened course data. Reason: ' . h($l['reason']) : 'Viewed ' . h($l['reason']) ?></td></tr>
    <?php endforeach; ?></tbody>
  </table></div>
  <?php endif; ?>
  <?php if (!$archived && $role === 'instructor'): ?>
  <form method="post" action="<?= h(url('courses/' . $course['id'] . '/archive')) ?>" class="archive-form" data-confirm="Archive this course? It becomes read-only, and its content is deleted one year from now.">
    <?= csrf_field() ?>
    <button class="btn ghost small" type="submit">Archive course at end of term</button>
  </form>
  <?php endif; ?>
</section>
<?php endif; ?>
