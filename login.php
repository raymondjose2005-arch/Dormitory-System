<?php
declare(strict_types=1);

require __DIR__ . '/includes/init.php';

require_db_ready();

if (auth_user() !== null) {
    redirect('index.php');
}

$error = '';

if (is_post()) {
    csrf_verify();

    $username = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    if ($username === '' || $password === '') {
        $error = 'Please enter your username and password.';
    } else {
        $stmt = db()->prepare('SELECT id, username, password_hash, full_name, role FROM users WHERE username = ? LIMIT 1');
        $stmt->execute([$username]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, (string)$user['password_hash'])) {
            $error = 'Invalid username or password.';
        } else {
            login_user($user);
            flash_set('success', 'Welcome back!');
            redirect('index.php');
        }
    }
}
?>
<!doctype html>
<html lang="en">
  <head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>DMS | Login</title>
    <?php $cssVersion = @filemtime(__DIR__ . '/assets/css/homepage.css') ?: time(); ?>
    <link rel="stylesheet" href="assets/css/homepage.css?v=<?= (int)$cssVersion ?>" />
  </head>
  <body class="auth-page">
    <div class="auth-shell">
      <div class="card auth-card">
        <div class="brand" style="margin-bottom: 10px">
          <div class="logo" aria-hidden="true">DMS</div>
          <div class="brand-text">
            <div class="brand-name">Dormitory Management</div>
            <div class="brand-sub">Sign in</div>
          </div>
        </div>

        <?php if ($error !== '') : ?>
        <div class="alert alert-danger"><?= h($error) ?></div>
        <?php endif; ?>

        <form method="post" class="form">
          <?= csrf_field() ?>

          <div class="field">
            <label for="username">Username</label>
            <input id="username" name="username" type="text" autocomplete="username" required />
          </div>

          <div class="field">
            <label for="password">Password</label>
            <input id="password" name="password" type="password" autocomplete="current-password" required />
          </div>

          <div class="actions">
            <button class="btn primary" type="submit">Sign in</button>
            <a class="link" href="setup.php">Run setup</a>
          </div>
        </form>

        <p class="muted" style="font-size: 12px; margin: 12px 0 0">
          Default admin after setup: <strong>admin / admin123</strong>
        </p>
      </div>
    </div>
  </body>
</html>
