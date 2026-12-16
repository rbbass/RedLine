<section class="narrow">
  <p class="eyebrow">RedLine</p>
  <h1>Sign in</h1>
  <form method="post" action="<?= h(url('login')) ?>" class="card stack" novalidate>
    <?= csrf_field() ?>
    <?php if (!empty($error)): ?><p class="form-error" role="alert"><?= h($error) ?></p><?php endif; ?>
    <div class="field">
      <label for="email">PSU email</label>
      <input type="email" id="email" name="email" required autocomplete="username" value="<?= h($email ?? '') ?>" placeholder="name@pdx.edu">
    </div>
    <div class="field">
      <label for="password">Password</label>
      <input type="password" id="password" name="password" required autocomplete="current-password">
    </div>
    <div class="actions">
      <button class="btn" type="submit">Sign in</button>
      <a href="<?= h(url('forgot')) ?>">Forgot your password?</a>
    </div>
  </form>
  <p>New to RedLine? <a href="<?= h(url('signup')) ?>">Create an account</a>.</p>
</section>
