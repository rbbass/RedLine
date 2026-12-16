<section class="hero compact">
  <p class="eyebrow">Administration</p>
  <h1>Admin</h1>
</section>

<section class="card" aria-labelledby="pending-h">
  <h2 id="pending-h">Instructor accounts waiting for approval</h2>
  <?php if (!$pending): ?><p>None right now.</p><?php else: ?>
  <div class="table-wrap"><table>
    <thead><tr><th scope="col">Name</th><th scope="col">Email</th><th scope="col">Signed up</th><th scope="col">Decision</th></tr></thead>
    <tbody>
    <?php foreach ($pending as $u): ?>
      <tr>
        <td><?= h($u['first_name'] . ' ' . $u['last_name']) ?></td>
        <td><?= h($u['email']) ?></td>
        <td><?= h(fmt_time($u['created_at'], false)) ?></td>
        <td class="inline-forms">
          <form method="post" action="<?= h(url('admin/instructors/' . $u['id'] . '/approve')) ?>"><?= csrf_field() ?><button class="btn small" type="submit">Approve <span class="sr-only"><?= h($u['first_name']) ?></span></button></form>
          <form method="post" action="<?= h(url('admin/instructors/' . $u['id'] . '/deny')) ?>"><?= csrf_field() ?><button class="btn small ghost" type="submit">Deny <span class="sr-only"><?= h($u['first_name']) ?></span></button></form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>

<section class="card" aria-labelledby="admins-h">
  <h2 id="admins-h">Administrators</h2>
  <ul class="plain">
    <?php foreach ($admins as $a): ?>
    <li class="inline-forms"><?= h($a['first_name'] . ' ' . $a['last_name']) ?> (<?= h($a['email']) ?>)
      <?php if (count($admins) > 1): ?>
      <form method="post" action="<?= h(url('admin/admins/' . $a['id'] . '/remove')) ?>" data-confirm="Remove <?= h($a['first_name']) ?> as an administrator?"><?= csrf_field() ?><button class="linklike" type="submit">Remove<span class="sr-only"> <?= h($a['first_name']) ?></span></button></form>
      <?php endif; ?>
    </li>
    <?php endforeach; ?>
  </ul>
  <form method="post" action="<?= h(url('admin/admins')) ?>" class="inline-form">
    <?= csrf_field() ?>
    <label for="admin-email">Add an administrator by email</label>
    <input type="email" id="admin-email" name="email" required placeholder="name@pdx.edu">
    <button class="btn small" type="submit">Add</button>
  </form>
</section>

<section class="card" aria-labelledby="courses-h">
  <h2 id="courses-h">Courses</h2>
  <p class="hint">Opening a course's data asks for a reason, and every page you view in it is logged. The course instructors can see that log.</p>
  <div class="table-wrap"><table>
    <thead><tr><th scope="col">Course</th><th scope="col">Term</th><th scope="col">Students</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Action</span></th></tr></thead>
    <tbody>
    <?php foreach ($courses as $c): ?>
      <tr>
        <td><?= h($c['code'] . ': ' . $c['title']) ?></td>
        <td><?= h($c['term']) ?></td>
        <td><?= (int)$c['students'] ?></td>
        <td><?= $c['archived_at'] ? 'Archived; deleted after ' . h(fmt_time($c['purge_after'], false)) : 'Active' ?></td>
        <td><a href="<?= h(url('admin/access/' . $c['id'])) ?>">Open (logged)<span class="sr-only"> <?= h($c['code']) ?></span></a></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</section>

<section class="card" aria-labelledby="log-h">
  <h2 id="log-h">Audit log (latest 200)</h2>
  <div class="table-wrap"><table class="compact">
    <thead><tr><th scope="col">When</th><th scope="col">Who</th><th scope="col">Action</th><th scope="col">Course</th><th scope="col">Detail</th></tr></thead>
    <tbody>
    <?php foreach ($log as $l): ?>
      <tr>
        <td><?= h(fmt_time($l['created_at'])) ?></td>
        <td><?= h(trim(($l['first_name'] ?? '') . ' ' . ($l['last_name'] ?? '')) ?: '—') ?></td>
        <td><?= h($l['action']) ?></td>
        <td><?= h($l['code'] ?? '') ?></td>
        <td><?= h(trim(($l['target_type'] ? $l['target_type'] . ' ' . $l['target_id'] : '') . ' ' . ($l['reason'] ?? ''))) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</section>
