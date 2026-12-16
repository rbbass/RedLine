<section class="hero compact">
  <p class="eyebrow">Instructors and TAs</p>
  <h1>Review queue</h1>
</section>

<form method="get" action="<?= h(url('reviews')) ?>" class="card filters">
  <div class="field">
    <label for="f-course">Course</label>
    <select id="f-course" name="course">
      <option value="">All my courses</option>
      <?php foreach ($courses as $c): ?><option value="<?= (int)$c['id'] ?>"<?= $f['course'] === (int)$c['id'] ? ' selected' : '' ?>><?= h($c['code'] . ' · ' . $c['term']) ?></option><?php endforeach; ?>
    </select>
  </div>
  <?php if ($sections): ?>
  <div class="field">
    <label for="f-section">Section</label>
    <select id="f-section" name="section"><option value="">All sections</option>
      <?php foreach ($sections as $s): ?><option value="<?= (int)$s['id'] ?>"<?= $f['section'] === (int)$s['id'] ? ' selected' : '' ?>><?= h($s['label']) ?></option><?php endforeach; ?>
    </select>
  </div>
  <?php endif; ?>
  <?php if ($projects): ?>
  <div class="field">
    <label for="f-project">Project</label>
    <select id="f-project" name="project"><option value="">All projects</option>
      <?php foreach ($projects as $p): ?><option value="<?= (int)$p['id'] ?>"<?= $f['project'] === (int)$p['id'] ? ' selected' : '' ?>><?= h($p['title']) ?></option><?php endforeach; ?>
    </select>
  </div>
  <?php endif; ?>
  <div class="field">
    <label for="f-status">Status</label>
    <select id="f-status" name="status">
      <?php foreach (['waiting' => 'Waiting for review', 'returned' => 'Returned to team', 'approved' => 'Approved', 'all' => 'All'] as $k => $v): ?>
      <option value="<?= $k ?>"<?= $f['status'] === $k ? ' selected' : '' ?>><?= $v ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="actions"><button class="btn small" type="submit">Filter</button></div>
</form>

<section class="card" aria-labelledby="q-h">
  <h2 id="q-h"><?= count($rows) ?> submission<?= count($rows) === 1 ? '' : 's' ?>, oldest first</h2>
  <?php if (!$rows): ?><p>Nothing here. Change the filters to see other submissions.</p><?php else: ?>
  <div class="table-wrap"><table>
    <thead><tr><th scope="col">Team</th><th scope="col">Project</th><th scope="col">Course</th><th scope="col">Submitted</th><th scope="col">Status</th><th scope="col">Reviewers</th><th scope="col"><span class="sr-only">Open</span></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): $late = $r['due_at'] && $r['submitted_at'] > $r['due_at']; ?>
      <tr>
        <th scope="row"><?= h($r['team_name']) ?></th>
        <td><?= h($r['project_title']) ?>, Rev <?= h($r['rev']) ?></td>
        <td><?= h($r['code']) ?></td>
        <td><?= h(fmt_time($r['submitted_at'])) ?><?= $late ? ' <span class="badge st-late">Late</span>' : '' ?></td>
        <td><?= status_badge($r['status'], (int)$r['earlier'] > 0) ?></td>
        <td><?= h($r['reviewers'] ?? '') ?: '<span class="meta">None yet</span>' ?></td>
        <td><a class="btn small" href="<?= h(url('submissions/' . $r['id'])) ?>">Review<span class="sr-only"> <?= h($r['team_name'] . ' ' . $r['project_title']) ?></span></a></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>
