<?php
require_once __DIR__ . '/../includes/bootstrap.php';

// If already logged in, go straight to the dashboard.
if (Auth::check()) {
    redirect('../dashboard.php');
}

$error_message = '';
$info_message  = '';

if (isset($_GET['timeout']))  $info_message = 'Your session has expired. Please sign in again.';
if (isset($_GET['changed']))  $info_message = 'Password changed. Please sign in with your new password.';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Auth::csrfVerify();

    $email    = strtolower(trim($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $ip       = client_ip();

    if ($email === '' || $password === '') {
        $error_message = 'Please fill in both fields.';
    } else {
        // --- Rate limit ------------------------------------------------------
        $sinceTs = date('Y-m-d H:i:s', time() - LOGIN_LOCKOUT_SECONDS);
        try {
            $row = Database::first(
                "SELECT COUNT(*) AS c FROM login_attempts
                 WHERE success = 0 AND attempted_at >= ?
                   AND (ip = ? OR email = ?)",
                'sss',
                [$sinceTs, $ip, $email]
            );
            $fails = (int) ($row['c'] ?? 0);
        } catch (\Throwable $e) {
            // login_attempts table not yet created; skip rate limit silently.
            error_log('login_attempts missing: ' . $e->getMessage());
            $fails = 0;
        }

        if ($fails >= LOGIN_MAX_ATTEMPTS) {
            $error_message = 'Too many failed attempts. Please try again later.';
        } else {
            $user = Database::first(
                'SELECT id, fullname, position, role, password, default_password_status
                 FROM users WHERE email = ? LIMIT 1',
                's',
                [$email]
            );

            $ok = $user && password_verify($password, $user['password']);

            // Log attempt (best effort).
            try {
                Database::execute(
                    'INSERT INTO login_attempts (ip, email, success) VALUES (?, ?, ?)',
                    'ssi',
                    [$ip, $email, $ok ? 1 : 0]
                );
            } catch (\Throwable $e) { /* table may not exist yet */ }

            if (!$ok) {
                $error_message = 'Incorrect email or password. Please try again.';
            } else {
                // Rehash if the stored hash is outdated.
                if (password_needs_rehash($user['password'], PASSWORD_DEFAULT)) {
                    $newHash = password_hash($password, PASSWORD_DEFAULT);
                    Database::execute(
                        'UPDATE users SET password = ? WHERE id = ?',
                        'si',
                        [$newHash, (int) $user['id']]
                    );
                }

                // Forced password change for default-password accounts.
                if ((int) $user['default_password_status'] === 0) {
                    Auth::regenerateId();
                    $_SESSION['temp_user_id']  = (int) $user['id'];
                    $_SESSION['temp_fullname'] = $user['fullname'];
                    redirect('change_password.php');
                }

                // Normal login — regenerate session id to prevent fixation.
                Auth::regenerateId();
                $_SESSION['user_id']        = (int) $user['id'];
                $_SESSION['fullname']       = $user['fullname'];
                $_SESSION['position']       = $user['position'];
                $_SESSION['role']           = (int) $user['role'];
                $_SESSION['_last_activity'] = time();

                // Record login history (best effort).
                try {
                    Database::execute(
                        'INSERT INTO login_history (user_id, ip_address, user_agent) VALUES (?, ?, ?)',
                        'iss',
                        [
                            (int) $user['id'],
                            $ip,
                            substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255),
                        ]
                    );
                } catch (\Throwable $e) { /* ignore */ }

                redirect('../dashboard.php');
            }
        }
    }
}
?>
<!doctype html>
<html lang="en" dir="ltr" data-bs-theme="light" data-bs-theme-color="theme-color-default">
  <head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <title><?= e(APP_NAME) ?> | Login</title>

    <link rel="shortcut icon" href="../../assets/images/favicon.ico">
    <link rel="stylesheet" href="../../assets/css/core/libs.min.css">
    <link rel="stylesheet" href="../../assets/css/hope-ui.min.css?v=5.0.0">
    <link rel="stylesheet" href="../../assets/css/custom.min.css?v=5.0.0">
    <link rel="stylesheet" href="auth.css">
  </head>
  <body class="romd-auth romd-auth--signin">
    <div class="login-container">
      <div class="login-content">
        <div class="brand-section col-md-5">
          <img src="../../assets/images/tesdalogo.png" alt="TESDA Logo" class="img-fluid">
          <h2 style="color: #fff;">Regional Operations Management Division</h2>
          <p>Incoming - Outgoing Document Tracking System</p>
        </div>

        <div class="login-form-section col-md-7">
          <h2>Welcome Back</h2>
          <p>Please sign in to continue to ROMD</p>

          <?php if (!empty($info_message)) : ?>
            <div class="alert alert-info" role="alert">
              <i class="fas fa-info-circle me-2"></i><?= e($info_message) ?>
            </div>
          <?php endif; ?>

          <?php if (!empty($error_message)) : ?>
            <div class="alert alert-warning" role="alert">
              <i class="fas fa-exclamation-circle me-2"></i><?= e($error_message) ?>
            </div>
          <?php endif; ?>

          <form action="sign-in.php" method="POST" autocomplete="on">
            <?= Auth::csrfField() ?>
            <div class="mb-4">
              <label for="email" class="form-label">Email Address</label>
              <input type="email" class="form-control" id="email" name="email"
                     value="<?= e($_POST['email'] ?? '') ?>"
                     placeholder="Enter your email" required autofocus>
            </div>
            <div class="mb-4">
              <label for="password" class="form-label">Password</label>
              <input type="password" class="form-control" id="password" name="password"
                     placeholder="Enter your password" required>
            </div>
            <button type="submit" class="btn btn-primary btn-login w-100">Sign In</button>
          </form>
        </div>
      </div>
    </div>

    <script src="../../assets/js/core/libs.min.js"></script>
    <script src="../../assets/js/core/external.min.js"></script>
    <script src="../../assets/js/hope-ui.js" defer></script>
  </body>
</html>
