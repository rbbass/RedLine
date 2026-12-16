<section>
  <p class="eyebrow">Prototype only</p>
  <h1>Demo accounts</h1>
  <p>Switch to any confirmed account without a password. This page exists only when RedLine runs in development mode. The demo password for every seeded account is in <code>scripts/seed.php</code>.</p>
  <div class="table-wrap">
  <table>
    <thead><tr><th scope="col">Name</th><th scope="col">Email</th><th scope="col">Account type</th><th scope="col"><span class="sr-only">Action</span></th></tr></thead>
    <tbody>
    <?php foreach ($users as $u): ?>
      <tr>
        <td><?= h($u['first_name'] . ' ' . $u['last_name']) ?></td>
        <td><?= h($u['email']) ?></td>
        <td><?= $u['is_admin'] ? 'Admin' : ($u['instructor_status'] === 'approved' ? 'Instructor' : ($u['instructor_status'] === 'pending' ? 'Instructor (pending)' : 'Student / TA')) ?></td>
        <td>
          <form method="post" action="<?= h(url('dev/login-as')) ?>"><?= csrf_field() ?>
            <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
            <button class="btn small ghost" type="submit">Sign in as <?= h($u['first_name']) ?></button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
</section>
