<?php
/** @var array $course @var string $active */
$tabs = ['' => 'Overview', '/roster' => 'Roster', '/teams' => 'Teams'];
?>
<div class="course-head">
  <p class="eyebrow"><?= h($course['code']) ?> · <?= h($course['term']) ?><?= $course['archived_at'] ? ' · Archived' : '' ?></p>
  <h1><?= h($course['title']) ?></h1>
  <?php if ($course['archived_at']): ?>
    <p class="notice">This course is archived and read-only. Its content will be deleted after <?= h(fmt_time($course['purge_after'], false)) ?>.</p>
  <?php endif; ?>
  <nav class="tabs" aria-label="Course">
    <ul>
      <?php foreach ($tabs as $suffix => $label): ?>
      <li><a href="<?= h(url('courses/' . $course['id'] . $suffix)) ?>"<?= $active === $suffix ? ' aria-current="page"' : '' ?>><?= h($label) ?></a></li>
      <?php endforeach; ?>
      <li><a href="<?= h(url('reviews?course=' . $course['id'])) ?>">Review queue</a></li>
    </ul>
  </nav>
</div>
