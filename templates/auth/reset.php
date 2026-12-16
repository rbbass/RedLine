<section class="narrow">
  <p class="eyebrow">RedLine</p>
  <h1>Choose a new password</h1>
  <form method="post" action="<?= h(url('reset')) ?>" class="card stack">
    <?= csrf_field() ?>
    <input type="hidden" name="token" value="<?= h($token) ?>">
    <?php if (!empty($error)): ?><p class="form-error" role="alert"><?= h($error) ?></p><?php endif; ?>
    <div class="field">
      <label for="password">New password</label>
      <input type="password" id="password" name="password" required minlength="10" autocomplete="new-password" aria-describedby="pw-hint">
      <p class="hint" id="pw-hint">At least 10 characters.</p>
    </div>
    <div class="field">
      <label for="password2">Confirm new password</label>
      <input type="password" id="password2" name="password2" required minlength="10" autocomplete="new-password">
    </div>
    <div class="actions"><button class="btn" type="submit">Save password</button></div>
  </form>
</section>
