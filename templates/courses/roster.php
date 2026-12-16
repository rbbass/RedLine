<?php
$active = '/roster';
require __DIR__ . '/_nav.php';
$archived = (bool)$course['archived_at'];
$canEdit = !$archived && $role !== 'ta';
$sectionLabel = function (?int $id) use ($sections) {
    foreach ($sections as $s) if ((int)$s['id'] === $id) return $s['label'];
    return null;
};
?>
<?php if ($preview): $ok = count(array_filter($preview['rows'], fn($r) => !$r['problems'])); $bad = count($preview['rows']) - $ok; ?>
<section class="card accent-left" id="preview" aria-labelledby="preview-h" tabindex="-1">
  <h2 id="preview-h">Check the import: <?= h($preview['filename']) ?></h2>
  <p><?= $ok ?> student<?= $ok === 1 ? '' : 's' ?> ready to import<?= $bad ? ", <strong>$bad row" . ($bad > 1 ? 's' : '') . ' will be skipped</strong>' : '' ?>.
    <?= $preview['section_id'] ? 'Section: <strong>' . h($sectionLabel($preview['section_id'])) . '</strong> (for rows without their own Section column).' : '' ?>
    Grade and activity columns in the file are ignored and not stored.</p>
  <div class="table-wrap"><table class="compact">
    <caption class="sr-only">Rows in the uploaded file</caption>
    <thead><tr><th scope="col">Name</th><th scope="col">Email</th><th scope="col">SIS ID</th><th scope="col">Section</th><th scope="col">Result</th></tr></thead>
    <tbody>
    <?php foreach ($preview['rows'] as $r): ?>
      <tr class="<?= $r['problems'] ? 'row-bad' : '' ?>">
        <td><?= h($r['full_name']) ?></td><td><?= h($r['email']) ?></td><td><?= h($r['sis_id']) ?></td>
        <td><?= h($r['section'] ?: ($sectionLabel($preview['section_id']) ?? '')) ?></td>
        <td><?= $r['problems'] ? 'Skipped: ' . h(implode('; ', $r['problems'])) : ($r['exists'] ? 'Update' : 'Add') ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <form method="post" action="<?= h(url('courses/' . $course['id'] . '/roster/import')) ?>" class="stack">
    <?= csrf_field() ?>
    <?php if ($preview['missing']): ?>
    <fieldset class="field">
      <legend><?= count($preview['missing']) ?> current student<?= count($preview['missing']) > 1 ? 's are' : ' is' ?> not in this file<?= $preview['section_id'] ? ' (in this section)' : '' ?></legend>
      <p class="hint"><?= h(implode(', ', array_column($preview['missing'], 'full_name'))) ?></p>
      <label class="choice"><input type="checkbox" name="mark_missing" value="1"> Mark them as dropped (their submitted work is kept)</label>
    </fieldset>
    <?php endif; ?>
    <div class="actions">
      <button class="btn" type="submit">Import <?= $ok ?> student<?= $ok === 1 ? '' : 's' ?></button>
      <button class="btn ghost" type="submit" name="cancel" value="1">Cancel</button>
    </div>
  </form>
</section>
<?php endif; ?>

<?php if ($canEdit): ?>
<div class="two-col">
<section class="card" aria-labelledby="upload-h">
  <h2 id="upload-h">Upload the Canvas roster</h2>
  <p>In Canvas, export the class list as a CSV with email addresses. You'll see a preview before anything changes. Uploading again later adds new students and can mark dropped ones, without deleting any work.</p>
  <form method="post" action="<?= h(url('courses/' . $course['id'] . '/roster/preview')) ?>" enctype="multipart/form-data" class="stack">
    <?= csrf_field() ?>
    <div class="field"><label for="roster">Roster file (.csv)</label><input id="roster" name="roster" type="file" accept=".csv,text/csv" required></div>
    <div class="field">
      <label for="section_id">Section for this file</label>
      <select id="section_id" name="section_id" aria-describedby="sec-hint">
        <option value="">No section / use the file's Section column</option>
        <?php foreach ($sections as $s): ?><option value="<?= (int)$s['id'] ?>">Section <?= h($s['label']) ?></option><?php endforeach; ?>
      </select>
      <p class="hint" id="sec-hint">The Canvas export has no section column, so upload one file per section, or add a "Section" column yourself.</p>
    </div>
    <div class="actions"><button class="btn" type="submit">Preview import</button></div>
  </form>
</section>
<section class="card" aria-labelledby="sections-h">
  <h2 id="sections-h">Sections</h2>
  <ul class="plain"><?php foreach ($sections as $s): ?><li>Section <?= h($s['label']) ?></li><?php endforeach; ?></ul>
  <?php if (count($sections) < 4): ?>
  <form method="post" action="<?= h(url('courses/' . $course['id'] . '/sections')) ?>" class="inline-form">
    <?= csrf_field() ?>
    <label for="sec-label">Add a section</label>
    <input id="sec-label" name="label" maxlength="10" required placeholder="003">
    <button class="btn small" type="submit">Add</button>
  </form>
  <?php endif; ?>
</section>
</div>
<?php endif; ?>

<section class="card" aria-labelledby="students-h">
  <h2 id="students-h">Students (<?= count(array_filter($students, fn($s) => !$s['dropped_at'])) ?>)</h2>
  <?php if (!$students): ?><p>No students yet. Upload the roster above.</p><?php else: ?>
  <div class="table-wrap"><table>
    <thead><tr><th scope="col">Name</th><th scope="col">Email</th><th scope="col">SIS ID</th><th scope="col">Section</th><th scope="col">Team</th><th scope="col">Account</th></tr></thead>
    <tbody>
    <?php foreach ($students as $s): ?>
      <tr class="<?= $s['dropped_at'] ? 'row-muted' : '' ?>">
        <td><?= h($s['full_name']) ?><?= $s['dropped_at'] ? ' <span class="badge">Dropped</span>' : '' ?></td>
        <td><?= h($s['email']) ?></td><td><?= h($s['sis_id']) ?></td><td><?= h($s['section_label']) ?></td>
        <td><?= h($s['team_names'] ?? '') ?: '<span class="meta">None</span>' ?></td>
        <td><?= $s['user_id'] ? 'Active' : '<span class="meta">Not signed up</span>' ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>
