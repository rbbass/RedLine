<section class="narrow">
  <p class="eyebrow">Logged access</p>
  <h1>Open <?= h($course['code']) ?> class data</h1>
  <form method="post" action="<?= h(url('admin/access/' . $course['id'])) ?>" class="card stack">
    <?= csrf_field() ?>
    <input type="hidden" name="next" value="<?= h($next) ?>">
    <p>You aren't a member of <strong><?= h($course['code'] . ': ' . $course['title']) ?></strong>. Student work is an education record under FERPA, so RedLine records your reason and every page you open in this course. The course instructors can see this log.</p>
    <div class="field">
      <label for="reason">Reason for access</label>
      <input type="text" id="reason" name="reason" required minlength="5" maxlength="300" placeholder="e.g. Instructor asked for help with team setup">
    </div>
    <div class="actions"><button class="btn" type="submit">Open course data</button> <a href="<?= h(url('admin')) ?>">Cancel</a></div>
  </form>
</section>
