<?php
$staff = $access === 'staff';
$data = ['api' => url('api'), 'base' => url(''), 'submissionId' => (int)$sub['id'], 'csrf' => csrf_token(), 'staff' => $staff];
?>
<div class="viewer-head">
  <div>
    <p class="eyebrow"><a href="<?= h(url('courses/' . $course['id'])) ?>"><?= h($course['code']) ?></a> ·
      <a href="<?= h(url('teams/' . $team['id'])) ?>"><?= h($team['name']) ?></a> ·
      <a href="<?= h(url('teams/' . $team['id'] . '/projects/' . $project['id'])) ?>"><?= h($project['title']) ?></a></p>
    <h1>Rev <?= h($sub['rev']) ?> <?= status_badge($sub['status']) ?></h1>
    <p class="meta">Submitted <?= h(fmt_time($sub['submitted_at'])) ?><?= $sub['note'] ? ' · Note from team: “' . h($sub['note']) . '”' : '' ?></p>
  </div>
  <?php if (count($revisions) > 1): ?>
  <nav aria-label="Revisions" class="rev-nav">
    <span class="meta">Revisions:</span>
    <?php foreach ($revisions as $r): ?>
      <a href="<?= h(url('submissions/' . $r['id'])) ?>"<?= (int)$r['id'] === (int)$sub['id'] ? ' aria-current="page"' : '' ?>>Rev <?= h($r['rev']) ?></a>
    <?php endforeach; ?>
  </nav>
  <?php endif; ?>
</div>

<div class="viewer" id="viewer">
  <div class="v-toolbar" role="toolbar" aria-label="Viewer tools" aria-controls="pages">
    <div class="tb-group">
      <?php if (count($docs) > 1): ?>
      <label for="doc-select" class="sr-only">Document</label>
      <select id="doc-select">
        <?php foreach ($docs as $i => $d): ?><option value="<?= (int)$d['id'] ?>"><?= h($d['filename']) ?></option><?php endforeach; ?>
      </select>
      <?php else: ?>
      <span class="doc-name"><?= h($docs[0]['filename'] ?? 'No file') ?></span>
      <?php endif; ?>
    </div>
    <div class="tb-group" aria-label="Zoom">
      <button type="button" class="tb-btn" data-zoom="out" aria-label="Zoom out">−</button>
      <span id="zoom-label" class="zoom-label" aria-live="polite">100%</span>
      <button type="button" class="tb-btn" data-zoom="in" aria-label="Zoom in">+</button>
      <button type="button" class="tb-btn" data-zoom="fit">Fit width</button>
    </div>
    <?php if ($staff): ?>
    <div class="tb-group" role="group" aria-label="Markup tool">
      <button type="button" class="tb-btn" data-tool="select" aria-pressed="true">Pan / select</button>
      <button type="button" class="tb-btn" data-tool="pen" aria-pressed="false">Pen</button>
      <button type="button" class="tb-btn" data-tool="cloud" aria-pressed="false">Cloud</button>
      <button type="button" class="tb-btn" data-tool="arrow" aria-pressed="false">Arrow + note</button>
      <button type="button" class="tb-btn" data-tool="rect" aria-pressed="false">Rectangle</button>
      <button type="button" class="tb-btn" data-tool="pin" aria-pressed="false">Numbered pin</button>
    </div>
    <div class="tb-group" role="group" aria-label="Pen color">
      <button type="button" class="tb-btn pen-btn" data-pen="red" aria-pressed="true"><span class="swatch pen-red" aria-hidden="true"></span>Red: Add</button>
      <button type="button" class="tb-btn pen-btn" data-pen="yellow" aria-pressed="false"><span class="swatch pen-yellow" aria-hidden="true"></span>Yellow: Delete</button>
      <button type="button" class="tb-btn pen-btn" data-pen="blue" aria-pressed="false"><span class="swatch pen-blue" aria-hidden="true"></span>Blue: Comment</button>
    </div>
    <div class="tb-group">
      <button type="button" class="tb-btn" id="add-item-kbd">Add item without drawing</button>
    </div>
    <?php endif; ?>
    <div class="tb-group">
      <a class="tb-btn" id="download-link" href="<?= h(url('files/' . ($docs[0]['id'] ?? 0) . '?download=1')) ?>">Download original PDF</a>
    </div>
  </div>

  <div class="v-body">
    <div class="v-pages" id="pages" tabindex="0" aria-label="Drawing pages. Markups are listed as text in the review items panel.">
      <p class="v-loading">Loading drawing…</p>
    </div>
    <aside class="v-panel" aria-labelledby="panel-h">
      <h2 id="panel-h" class="sr-only">Review items</h2>
      <details class="legend-box" open>
        <summary>Pen colors</summary>
        <ul class="legend-list small">
          <li><span class="swatch pen-red" aria-hidden="true"></span><strong>Red (Add):</strong> additions, new dimensions, or items to be inserted.</li>
          <li><span class="swatch pen-yellow" aria-hidden="true"></span><strong>Yellow (Delete):</strong> deletions, items to be removed, or areas to be cleared.</li>
          <li><span class="swatch pen-blue" aria-hidden="true"></span><strong>Blue (Comment):</strong> comments, questions, or instructions for the drafter; not printed on the final drawing.</li>
        </ul>
      </details>
      <div id="panel"><p>Loading review items…</p></div>
    </aside>
  </div>
</div>

<dialog id="note-dlg" aria-labelledby="note-dlg-h">
  <form method="dialog" id="note-form" class="stack">
    <h2 id="note-dlg-h">New item</h2>
    <p id="note-dlg-desc" class="meta"></p>
    <div class="field" id="note-page-field" hidden>
      <label for="note-page">Page</label>
      <input type="number" id="note-page" min="1" value="1">
    </div>
    <div class="field" id="note-pen-field" hidden>
      <label for="note-pen">Pen</label>
      <select id="note-pen"><option value="red">Red: Add</option><option value="yellow">Yellow: Delete</option><option value="blue">Blue: Comment</option></select>
    </div>
    <div class="field">
      <label for="note-text">Note for the team</label>
      <textarea id="note-text" rows="4" maxlength="2000" aria-describedby="note-hint"></textarea>
      <p class="hint" id="note-hint">Say what to change, e.g. “Add tolerance ±0.1 to the Ø12 hole.”</p>
    </div>
    <div class="actions">
      <button class="btn" value="save" type="submit">Save item</button>
      <button class="btn ghost" value="cancel" type="submit" formnovalidate>Cancel</button>
    </div>
  </form>
</dialog>

<div id="live" class="sr-only" aria-live="polite"></div>
<script type="application/json" id="viewer-data"><?= json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES) ?></script>
<script type="module" src="<?= h(url('js/viewer.js')) ?>"></script>
<noscript><p class="notice">The drawing viewer needs JavaScript. You can still download each PDF:
  <?php foreach ($docs as $d): ?><a href="<?= h(url('files/' . $d['id'])) ?>"><?= h($d['filename']) ?></a> <?php endforeach; ?></p></noscript>
