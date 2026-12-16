<?php
$err = fn(string $f) => isset($errors[$f]) ? '<p class="field-error" id="' . $f . '-err">' . h($errors[$f]) . '</p>' : '';
$inv = fn(string $f) => isset($errors[$f]) ? ' aria-invalid="true" aria-describedby="' . $f . '-err"' : '';
?>
<section class="narrow">
  <p class="eyebrow">RedLine</p>
  <h1>Create an account</h1>
  <p>Use your @pdx.edu email. We'll send a link to confirm it.</p>
  <form method="post" action="<?= h(url('signup')) ?>" class="card stack" novalidate>
    <?= csrf_field() ?>
    <?php if ($errors): ?><p class="form-error" role="alert">Please fix the <?= count($errors) === 1 ? 'problem' : count($errors) . ' problems' ?> below.</p><?php endif; ?>
    <div class="row2">
      <div class="field">
        <label for="first_name">First name</label>
        <input type="text" id="first_name" name="first_name" required maxlength="40" autocomplete="given-name" value="<?= h($in['first_name'] ?? '') ?>"<?= $inv('first_name') ?>>
        <?= $err('first_name') ?>
      </div>
      <div class="field">
        <label for="last_name">Last name</label>
        <input type="text" id="last_name" name="last_name" required maxlength="40" autocomplete="family-name" value="<?= h($in['last_name'] ?? '') ?>"<?= $inv('last_name') ?>>
        <?= $err('last_name') ?>
      </div>
    </div>
    <div class="field">
      <label for="email">PSU email</label>
      <input type="email" id="email" name="email" required autocomplete="email" placeholder="name@pdx.edu" value="<?= h($in['email'] ?? '') ?>"<?= $inv('email') ?>>
      <?= $err('email') ?>
    </div>
    <div class="row2">
      <div class="field">
        <label for="password">Password</label>
        <input type="password" id="password" name="password" required minlength="10" autocomplete="new-password" aria-describedby="pw-hint<?= isset($errors['password']) ? ' password-err' : '' ?>"<?= isset($errors['password']) ? ' aria-invalid="true"' : '' ?>>
        <p class="hint" id="pw-hint">At least 10 characters.</p>
        <?= $err('password') ?>
      </div>
      <div class="field">
        <label for="password2">Confirm password</label>
        <input type="password" id="password2" name="password2" required minlength="10" autocomplete="new-password"<?= $inv('password2') ?>>
        <?= $err('password2') ?>
      </div>
    </div>
    <fieldset class="field">
      <legend>I am</legend>
      <label class="choice"><input type="radio" name="role" value="student" <?= ($in['role'] ?? 'student') === 'student' ? 'checked' : '' ?>> A student</label>
      <label class="choice"><input type="radio" name="role" value="instructor" <?= ($in['role'] ?? '') === 'instructor' ? 'checked' : '' ?>> An instructor <span class="hint">(an administrator confirms instructor accounts)</span></label>
      <?= $err('role') ?>
    </fieldset>
    <div class="field">
      <label for="psu_id">PSU ID <span class="hint">(optional)</span></label>
      <input type="text" id="psu_id" name="psu_id" inputmode="numeric" maxlength="12" value="<?= h($in['psu_id'] ?? '') ?>">
    </div>
    <div class="actions"><button class="btn" type="submit">Create account</button></div>
  </form>
  <p>Already have an account? <a href="<?= h(url('login')) ?>">Sign in</a>.</p>
</section>
