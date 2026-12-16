<?php $err = fn(string $f) => isset($errors[$f]) ? '<p class="field-error" id="' . $f . '-err">' . h($errors[$f]) . '</p>' : ''; ?>
<section class="narrow">
  <p class="eyebrow">New course</p>
  <h1>Create a course</h1>
  <form method="post" action="<?= h(url('courses')) ?>" class="card stack" novalidate>
    <?= csrf_field() ?>
    <div class="row2">
      <div class="field">
        <label for="code">Course code</label>
        <input id="code" name="code" required maxlength="20" placeholder="ME 491" value="<?= h($in['code'] ?? '') ?>"<?= isset($errors['code']) ? ' aria-invalid="true" aria-describedby="code-err"' : '' ?>>
        <?= $err('code') ?>
      </div>
      <div class="field">
        <label for="term">Term</label>
        <input id="term" name="term" required maxlength="30" placeholder="Winter 2027" value="<?= h($in['term'] ?? '') ?>"<?= isset($errors['term']) ? ' aria-invalid="true" aria-describedby="term-err"' : '' ?>>
        <?= $err('term') ?>
      </div>
    </div>
    <div class="field">
      <label for="title">Course title</label>
      <input id="title" name="title" required maxlength="120" placeholder="Engineering Design Capstone" value="<?= h($in['title'] ?? '') ?>"<?= isset($errors['title']) ? ' aria-invalid="true" aria-describedby="title-err"' : '' ?>>
      <?= $err('title') ?>
    </div>
    <div class="field">
      <label for="sections">Sections</label>
      <input id="sections" name="sections" maxlength="60" placeholder="001, 002" value="<?= h($in['sections'] ?? '') ?>" aria-describedby="sections-hint<?= isset($errors['sections']) ? ' sections-err' : '' ?>">
      <p class="hint" id="sections-hint">Up to four section labels, separated by commas. Leave blank for one section (001).</p>
      <?= $err('sections') ?>
    </div>
    <div class="actions"><button class="btn" type="submit">Create course</button> <a href="<?= h(url('dashboard')) ?>">Cancel</a></div>
  </form>
</section>
