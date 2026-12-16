<section class="narrow">
  <p class="eyebrow">RedLine</p>
  <h1>Reset your password</h1>
  <form method="post" action="<?= h(url('forgot')) ?>" class="card stack">
    <?= csrf_field() ?>
    <div class="field">
      <label for="email">PSU email</label>
      <input type="email" id="email" name="email" required autocomplete="email" placeholder="name@pdx.edu">
    </div>
    <div class="actions"><button class="btn" type="submit">Email me a reset link</button></div>
  </form>
</section>
