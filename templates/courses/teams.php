<?php
$active = '/teams';
require __DIR__ . '/_nav.php';
$archived = (bool)$course['archived_at'];
$unassigned = array_filter($students, fn($s) => !$s['team_id']);
?>
<?php if (!$archived): ?>
<div class="three-col">
<section class="card" aria-labelledby="new-h">
  <h2 id="new-h">Create teams</h2>
  <form method="post" action="<?= h(url('courses/' . $course['id'] . '/teams')) ?>" class="stack">
    <?= csrf_field() ?>
    <div class="field"><label for="names">Team names</label><textarea id="names" name="names" rows="3" required aria-describedby="names-hint" placeholder="Team Alpha&#10;Team Bravo"></textarea>
      <p class="hint" id="names-hint">One per line.</p></div>
    <div class="actions"><button class="btn small" type="submit">Create</button></div>
  </form>
</section>
<section class="card" aria-labelledby="rand-h">
  <h2 id="rand-h">Random teams</h2>
  <form method="post" action="<?= h(url('courses/' . $course['id'] . '/teams/random')) ?>" class="stack">
    <?= csrf_field() ?>
    <p class="hint">Places the <?= count($unassigned) ?> students who aren't on a team into new, evenly sized teams.</p>
    <div class="field"><label for="size">About how many per team</label><input id="size" name="size" type="number" min="2" max="8" value="4"></div>
    <fieldset class="field"><legend>Mix sections?</legend>
      <label class="choice"><input type="radio" name="scope" value="section" checked> Keep each team within one section</label>
      <label class="choice"><input type="radio" name="scope" value="course"> Mix students from any section</label>
    </fieldset>
    <div class="actions"><button class="btn small" type="submit"<?= $unassigned ? '' : ' disabled' ?>>Generate</button></div>
  </form>
</section>
<section class="card" aria-labelledby="csv-h">
  <h2 id="csv-h">Teams from a CSV</h2>
  <form method="post" action="<?= h(url('courses/' . $course['id'] . '/teams/csv')) ?>" enctype="multipart/form-data" class="stack">
    <?= csrf_field() ?>
    <p class="hint">A CSV with an <strong>Email</strong> column and a <strong>Team</strong> column. Teams that don't exist yet are created.</p>
    <div class="field"><label for="teams_csv">Team file (.csv)</label><input id="teams_csv" name="teams_csv" type="file" accept=".csv,text/csv" required></div>
    <div class="actions"><button class="btn small" type="submit">Upload</button></div>
  </form>
</section>
</div>
<?php endif; ?>

<section class="card" aria-labelledby="assign-h">
  <h2 id="assign-h">Who's on which team</h2>
  <?php if (!$students): ?><p>No students yet. <a href="<?= h(url('courses/' . $course['id'] . '/roster')) ?>">Upload the roster</a> first.</p>
  <?php elseif (!$teams): ?><p>Create some teams above, then place students on them here.</p>
  <?php else: ?>
  <p class="hint">Pick a team for each student, then save. Teams can change at any time during the term: past submissions stay with the team that made them, and students who move can still read them.</p>
  <form method="post" action="<?= h(url('courses/' . $course['id'] . '/teams/assign')) ?>">
    <?= csrf_field() ?>
    <div class="table-wrap"><table class="compact">
      <thead><tr><th scope="col">Student</th><th scope="col">Section</th><th scope="col">Team</th></tr></thead>
      <tbody>
      <?php foreach ($students as $s): $sid = 'assign-' . (int)$s['id']; ?>
        <tr>
          <th scope="row"><label for="<?= $sid ?>"><?= h($s['full_name']) ?></label></th>
          <td><?= h($s['section_label']) ?></td>
          <td><select id="<?= $sid ?>" name="assign[<?= (int)$s['id'] ?>]"<?= $archived ? ' disabled' : '' ?>>
            <option value="0">No team</option>
            <?php foreach ($teams as $t): ?><option value="<?= (int)$t['id'] ?>"<?= (int)$s['team_id'] === (int)$t['id'] ? ' selected' : '' ?>><?= h($t['name']) ?></option><?php endforeach; ?>
          </select></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php if (!$archived): ?><div class="actions sticky-actions"><button class="btn" type="submit">Save team changes</button></div><?php endif; ?>
  </form>
  <?php endif; ?>
</section>

<?php if ($teams): ?>
<section aria-labelledby="teams-h">
  <h2 id="teams-h">Teams (<?= count($teams) ?>)</h2>
  <div class="grid">
  <?php foreach ($teams as $t): ?>
    <article class="card accent-top">
      <h3><a href="<?= h(url('teams/' . $t['id'])) ?>"><?= h($t['name']) ?></a></h3>
      <p class="meta"><?= count($t['members']) ?> member<?= count($t['members']) === 1 ? '' : 's' ?><?= $t['sections'] ? ' · Section' . (count($t['sections']) > 1 ? 's ' : ' ') . h(implode(', ', $t['sections'])) : '' ?></p>
      <ul class="plain"><?php foreach ($t['members'] as $m): ?><li><?= h($m['full_name']) ?></li><?php endforeach; ?></ul>
      <?php if ($t['past']): ?>
      <details><summary>Earlier members (<?= count($t['past']) ?>)</summary>
        <ul class="plain"><?php foreach ($t['past'] as $p): ?><li><?= h($p['full_name']) ?> <span class="meta">left <?= h(fmt_time($p['left_at'], false)) ?></span></li><?php endforeach; ?></ul>
      </details>
      <?php endif; ?>
      <?php if (!$archived): ?>
      <details><summary>Rename or remove</summary>
        <form method="post" action="<?= h(url('teams/' . $t['id'] . '/rename')) ?>" class="inline-form">
          <?= csrf_field() ?>
          <label for="rn-<?= (int)$t['id'] ?>">New name</label>
          <input id="rn-<?= (int)$t['id'] ?>" name="name" value="<?= h($t['name']) ?>" maxlength="60" required>
          <button class="btn small ghost" type="submit">Rename</button>
        </form>
        <form method="post" action="<?= h(url('teams/' . $t['id'] . '/archive')) ?>" data-confirm="Remove <?= h($t['name']) ?>? Its members become unassigned. Its past submissions are kept.">
          <?= csrf_field() ?><button class="linklike danger" type="submit">Remove team</button>
        </form>
      </details>
      <?php endif; ?>
    </article>
  <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>
