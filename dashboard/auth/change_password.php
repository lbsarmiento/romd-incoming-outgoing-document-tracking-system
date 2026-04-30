<?php
require_once __DIR__ . '/../includes/bootstrap.php';

// Reached only via sign-in when the account still has default_password_status = 0,
// OR via a logged-in user who wants to change their password voluntarily.
$tempUserId = $_SESSION['temp_user_id'] ?? null;
$userId     = Auth::id() ?? $tempUserId;

if (!$userId) {
    redirect('sign-in.php');
}

function romd_password_ok(string $pw): bool
{
    return strlen($pw) >= 8
        && preg_match('/[A-Za-z]/', $pw)
        && preg_match('/\d/', $pw);
}

$error_message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Auth::csrfVerify();

    $new_password     = (string) ($_POST['new_password']     ?? '');
    $confirm_password = (string) ($_POST['confirm_password'] ?? '');

    if (!romd_password_ok($new_password)) {
        $error_message = 'Password must be at least 8 characters and include both letters and numbers.';
    } elseif ($new_password !== $confirm_password) {
        $error_message = 'Passwords do not match.';
    } else {
        $hashed = password_hash($new_password, PASSWORD_DEFAULT);
        try {
            Database::execute(
                'UPDATE users SET password = ?, default_password_status = 1 WHERE id = ?',
                'si',
                [$hashed, (int) $userId]
            );

            // Force a fresh login with the new password.
            Auth::logout();
            redirect('sign-in.php?changed=1');
        } catch (\Throwable $e) {
            error_log('change_password update failed: ' . $e->getMessage());
            $error_message = 'Error updating password. Please try again.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en" dir="ltr" data-bs-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <title><?= e(APP_NAME) ?> | Change Password</title>

    <link rel="shortcut icon" href="../../assets/images/favicon.ico">
    <link rel="stylesheet" href="../../assets/css/core/libs.min.css">
    <link rel="stylesheet" href="../../assets/css/hope-ui.min.css?v=5.0.0">
    <link rel="stylesheet" href="../../assets/css/custom.min.css?v=5.0.0">
    <link rel="stylesheet" href="auth.css">
</head>
<body class="romd-auth romd-auth--change-pass">
    <div class="change-password-content">
        <div class="auth-card">
            <h2 class="text-center mb-4">Change Your Password</h2>
            <p class="text-center text-muted mb-4">Your account is using a default password. Please change it to continue.</p>

            <?php if (!empty($error_message)) : ?>
                <div class="alert alert-danger" role="alert"><?= e($error_message) ?></div>
            <?php endif; ?>

            <form method="POST" action="change_password.php" id="passwordForm">
                <?= Auth::csrfField() ?>
                <div class="form-group mb-3">
                    <label for="new_password" class="form-label">New Password</label>
                    <input type="password" class="form-control" id="new_password" name="new_password" required>
                    <div class="password-requirements">
                        At least 8 characters, including letters and numbers.
                    </div>
                </div>
                <div class="form-group mb-4">
                    <label for="confirm_password" class="form-label">Confirm New Password</label>
                    <input type="password" class="form-control" id="confirm_password" name="confirm_password" required>
                </div>
                <button type="submit" class="btn btn-primary w-100">Change Password</button>
            </form>
        </div>
    </div>

    <script src="../../assets/js/core/libs.min.js"></script>
    <script src="../../assets/js/hope-ui.js" defer></script>
</body>
</html>
