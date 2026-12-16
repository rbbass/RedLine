<section class="hero compact">
  <p class="eyebrow">Dashboard</p>
  <h1>Hello, <?= h($me['first_name']) ?></h1>
</section>

<?php if ($me['instructor_status'] === 'pending'): ?>
  <p class="notice">Your instructor account is waiting for an administrator to approve it. Until then you have student access.</p>
<?php endif; ?>

<?php if ($pendingInstructors): ?>
  <p class="notice"><a href="<?= h(url('admin')) ?>"><?= $pendingInstructors ?> instructor account<?= $pendingInstructors > 1 ? 's are' : ' is' ?> waiting for approval</a>.</p>
<?php endif; ?>

<?php if ($staffCourses || Auth::isApprovedInstructor($me)): ?>
<section aria-labelledby="teach-h">
  <div class="section-head">
    <h2 id="teach-h">Courses you teach</h2>
    <?php if (Auth::isApprovedInstructor($me)): ?><a class="btn small" href="<?= h(url('courses/new')) ?>">New course</a><?php endif; ?>
  </div>
  <?php if (!$staffCourses): ?><p class="card">No courses yet. Create one to upload a roster and set up teams.</p><?php endif; ?>
  <div class="grid">
  <?php foreach ($staffCourses as $c): ?>
    <article class="card accent-top">
      <h3><a href="<?= h(url('courses/' . $c['course_id'])) ?>"><?= h($c['code']) ?>: <?= h($c['course_title']) ?></a></h3>
      <p class="meta"><?= h($c['term']) ?> · <?= h(ROLE_LABELS[$c['role']]) ?><?= $c['archived_at'] ? ' · Archived' : '' ?></p>
      <p><?php if ($c['waiting']): ?><a href="<?= h(url('reviews?course=' . $c['course_id'])) ?>"><strong><?= $c['waiting'] ?></strong> submission<?= $c['waiting'] > 1 ? 's' : '' ?> waiting for review</a><?php else: ?>Nothing waiting for review.<?php endif; ?></p>
    </article>
  <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<?php if ($studentCourses): ?>
<section aria-labelledby="learn-h">
  <h2 id="learn-h">Your teams</h2>
  <?php foreach ($studentCourses as $c): ?>
    <article class="card">
      <h3><a href="<?= h(url('courses/' . $c['course_id'])) ?>"><?= h($c['code']) ?>: <?= h($c['course_title']) ?></a></h3>
      <p class="meta"><?= h($c['term']) ?><?= $c['section_label'] ? ' · Section ' . h($c['section_label']) : '' ?><?= $c['archived_at'] ? ' · Archived' : '' ?></p>
      <?php if (!$c['teams']): ?><p>You're not on a team yet. Your instructor will add you to one.</p><?php endif; ?>
      <?php foreach ($c['teams'] as $t): ?>
        <h4><a href="<?= h(url('teams/' . $t['id'])) ?>"><?= h($t['name']) ?></a></h4>
        <?php if (!$t['projects']): ?><p>No projects yet.</p><?php else: ?>
        <ul class="folder-list">
          <?php foreach ($t['projects'] as $p): ?>
          <li>
            <a href="<?= h(url('teams/' . $t['id'] . '/projects/' . $p['id'])) ?>"><?= h($p['title']) ?></a>
            <?= $p['status'] ? status_badge($p['status']) : '<span class="badge">Not started</span>' ?>
            <?php if ($p['open_items']): ?><span class="badge st-returned"><?= (int)$p['open_items'] ?> open item<?= $p['open_items'] > 1 ? 's' : '' ?></span><?php endif; ?>
            <?php if ($p['due_at']): ?><span class="meta">Due <?= h(fmt_time($p['due_at'])) ?></span><?php endif; ?>
          </li>
          <?php endforeach; ?>
        </ul>
        <?php endif; ?>
      <?php endforeach; ?>
    </article>
  <?php endforeach; ?>
</section>
<?php endif; ?>

<?php if (!$studentCourses && !$staffCourses && !Auth::isApprovedInstructor($me)): ?>
  <p class="card">You aren't in any RedLine course yet. When your instructor uploads the class roster, your course appears here automatically.</p>
<?php endif; ?>
