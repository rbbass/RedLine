<div class="course-head">
  <p class="eyebrow"><a href="<?= h(url('courses/' . $course['id'])) ?>"><?= h($course['code']) ?></a> ·
    <a href="<?= h(url('teams/' . $team['id'])) ?>"><?= h($team['name']) ?></a> · Project folder</p>
  <h1><?= h($project['title']) ?></h1>
  <p class="meta"><?= $project['due_at'] ? 'Due ' . h(fmt_time($project['due_at'])) : 'No due date' ?></p>
  <?php if ($project['instructions']): ?><p><?= nl2br(h($project['instructions'])) ?></p><?php endif; ?>
  <?php if ($docs): ?><p class="meta">Required drawings: <?= h(implode(', ', $docs)) ?></p><?php endif; ?>
</div>

<?php if ($canUpload): ?>
<section class="card accent-left" aria-labelledby="draft-h">
  <h2 id="draft-h"><?= $draft ? 'Draft: Rev ' . h($draft['rev']) : 'Start Rev ' . h($nextRev) ?></h2>
  <?php if ($draftDocs): ?>
    <p>Your team can see this draft. Reviewers can't see it until you submit.</p>
    <ul class="file-list">
      <?php foreach ($draftDocs as $d): ?>
      <li>
        <a href="<?= h(url('files/' . $d['id'])) ?>" target="_blank" rel="noopener"><?= h($d['filename']) ?></a>
        <span class="meta"><?= number_format($d['size'] / 1048576, 1) ?> MB</span>
        <form method="post" action="<?= h(url('documents/' . $d['id'] . '/delete')) ?>" data-confirm="Remove <?= h($d['filename']) ?> from the draft?"><?= csrf_field() ?>
          <button class="linklike danger" type="submit">Remove<span class="sr-only"> <?= h($d['filename']) ?></span></button></form>
      </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>

  <form method="post" action="<?= h(url('teams/' . $team['id'] . '/projects/' . $project['id'] . '/upload')) ?>" enctype="multipart/form-data" class="stack">
    <?= csrf_field() ?>
    <div class="dropzone">
      <label for="files">Add PDF drawings</label>
      <input id="files" name="files[]" type="file" accept="application/pdf,.pdf" multiple required aria-describedby="files-hint">
      <p class="hint" id="files-hint">PDF only, up to <?= (int)config('max_upload_mb') ?> MB each. You can add several files, now or later.</p>
    </div>
    <?php if (!$draft): ?>
    <div class="row2">
      <div class="field"><label for="rev">Revision label</label><input id="rev" name="rev" value="<?= h($nextRev) ?>" maxlength="10"></div>
      <div class="field"><label for="note">Note to the reviewer <span class="hint">(optional)</span></label><input id="note" name="note" maxlength="500"></div>
    </div>
    <?php endif; ?>
    <div class="actions"><button class="btn ghost" type="submit">Upload</button></div>
  </form>

  <?php if ($draft && $draftDocs): ?>
  <form method="post" action="<?= h(url('submissions/' . $draft['id'] . '/submit')) ?>" class="stack submit-form" data-confirm="Submit Rev <?= h($draft['rev']) ?> for review? After you submit, its files can't be changed.">
    <?= csrf_field() ?>
    <div class="field"><label for="submit-note">Note to the reviewer <span class="hint">(optional)</span></label>
      <textarea id="submit-note" name="note" rows="2" maxlength="500"><?= h($draft['note'] ?? '') ?></textarea></div>
    <div class="actions"><button class="btn" type="submit">Submit Rev <?= h($draft['rev']) ?> for review</button></div>
  </form>
  <?php endif; ?>
</section>
<?php endif; ?>

<section class="card" aria-labelledby="revs-h">
  <h2 id="revs-h">Revisions</h2>
  <?php $submitted = array_values(array_filter($subs, fn($s) => $s['status'] !== 'draft')); ?>
  <?php if (!$submitted): ?><p>Nothing submitted yet.</p><?php else: ?>
  <div class="table-wrap"><table>
    <thead><tr><th scope="col">Revision</th><th scope="col">Status</th><th scope="col">Submitted</th><th scope="col">Files</th><th scope="col">Open items</th><th scope="col"><span class="sr-only">Open</span></th></tr></thead>
    <tbody>
    <?php foreach ($submitted as $i => $s): $late = $project['due_at'] && $s['submitted_at'] > $project['due_at']; ?>
      <tr>
        <th scope="row">Rev <?= h($s['rev']) ?></th>
        <td><?= status_badge($s['status'], $i < count($submitted) - 1) ?><?= $late ? ' <span class="badge st-late">Late</span>' : '' ?></td>
        <td><?= h(fmt_time($s['submitted_at'])) ?><br><span class="meta">by <?= h($s['first_name'] . ' ' . $s['last_name']) ?></span></td>
        <td><?= (int)$s['doc_count'] ?></td>
        <td><?= (int)$s['open_items'] ?></td>
        <td><a class="btn small" href="<?= h(url('submissions/' . $s['id'])) ?>">Open<span class="sr-only"> Rev <?= h($s['rev']) ?></span></a></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>
