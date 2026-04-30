<?php
require_once __DIR__ . '/../includes/bootstrap.php';

$error_message = '';

/**
 * Basic password policy: at least 8 chars, with at least one letter and one digit.
 */
function romd_password_ok(string $pw): bool
{
    return strlen($pw) >= 8
        && preg_match('/[A-Za-z]/', $pw)
        && preg_match('/\d/', $pw);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Auth::csrfVerify();

    $first_name       = trim($_POST['first_name']       ?? '');
    $last_name        = trim($_POST['last_name']        ?? '');
    $email            = strtolower(trim($_POST['email'] ?? ''));
    $position         = trim($_POST['position']         ?? '');
    $password         = (string) ($_POST['password']         ?? '');
    $confirm_password = (string) ($_POST['confirm_password'] ?? '');

    $fullname = trim($first_name . ' ' . $last_name);

    $allowedPositions = [
        'Chief TESD Specialist',
        'Supervising TESD Specialist',
        'Admin Support Staff',
        'Technical Support Staff',
        'Project Support Staff',
    ];

    if ($first_name === '' || $last_name === '' || $email === ''
        || $position === '' || $password === '' || $confirm_password === '') {
        $error_message = 'All fields are required.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error_message = 'Invalid email address.';
    } elseif (!in_array($position, $allowedPositions, true)) {
        $error_message = 'Invalid position selected.';
    } elseif ($password !== $confirm_password) {
        $error_message = 'Passwords do not match.';
    } elseif (!romd_password_ok($password)) {
        $error_message = 'Password must be at least 8 characters and include letters and numbers.';
    } else {
        $existing = Database::first('SELECT id FROM users WHERE email = ? LIMIT 1', 's', [$email]);
        if ($existing) {
            $error_message = 'Email already exists.';
        } else {
            $hashed = password_hash($password, PASSWORD_DEFAULT);
            $role   = ROLE_USER; // Default to regular user (integer) — fixes legacy string bug.

            try {
                Database::execute(
                    'INSERT INTO users (email, password, fullname, position, role, updated_at)
                     VALUES (?, ?, ?, ?, ?, NOW())',
                    'ssssi',
                    [$email, $hashed, $fullname, $position, $role]
                );
                flash_set('success', 'Registration successful! Please log in.');
                redirect('sign-in.php');
            } catch (\Throwable $e) {
                error_log('sign-up insert failed: ' . $e->getMessage());
                $error_message = 'Error registering user.';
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
    <title><?= e(APP_NAME) ?> | Sign Up</title>

    <link rel="shortcut icon" href="../../assets/images/favicon.ico">
    <link rel="stylesheet" href="../../assets/css/core/libs.min.css">
    <link rel="stylesheet" href="../../assets/css/hope-ui.min.css?v=5.0.0">
    <link rel="stylesheet" href="../../assets/css/custom.min.css?v=5.0.0">
    <link rel="stylesheet" href="auth.css">
</head>
<body class="romd-auth romd-auth--signup">
<div class="login-content">
    <div class="row w-100 mx-0">
        <div class="col-md-8 mx-auto">
            <div class="card card-transparent auth-card">
                <div class="card-body">
                    <h2 class="text-center mb-3">Sign Up</h2>
                    <p class="text-center text-muted mb-4">Create your ROMD account</p>

                    <?php if (!empty($error_message)) : ?>
                        <div class="alert alert-warning text-center" role="alert">
                            <?= e($error_message) ?>
                        </div>
                    <?php endif; ?>

                    <form action="sign-up.php" method="POST">
                        <?= Auth::csrfField() ?>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="first_name" class="form-label">First Name</label>
                                <input type="text" name="first_name" class="form-control"
                                       id="first_name" value="<?= e($_POST['first_name'] ?? '') ?>" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="last_name" class="form-label">Last Name</label>
                                <input type="text" name="last_name" class="form-control"
                                       id="last_name" value="<?= e($_POST['last_name'] ?? '') ?>" required>
                            </div>
                        </div>
                        <div class="form-group mb-3">
                            <label for="email" class="form-label">Email</label>
                            <input type="email" name="email" class="form-control" id="email"
                                   value="<?= e($_POST['email'] ?? '') ?>" required>
                        </div>
                        <div class="form-group mb-3">
                            <label for="position" class="form-label">Position</label>
                            <select name="position" class="form-control" id="position" required>
                                <option value="">Select Position</option>
                                <?php foreach ($allowedPositions ?? [
                                    'Chief TESD Specialist',
                                    'Supervising TESD Specialist',
                                    'Admin Support Staff',
                                    'Technical Support Staff',
                                    'Project Support Staff',
                                ] as $p): ?>
                                    <option value="<?= e($p) ?>"
                                        <?= (($_POST['position'] ?? '') === $p) ? 'selected' : '' ?>>
                                        <?= e($p) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="password" class="form-label">Password</label>
                                <input type="password" name="password" class="form-control" id="password" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="confirm_password" class="form-label">Confirm Password</label>
                                <input type="password" name="confirm_password" class="form-control" id="confirm_password" required>
                            </div>
                        </div>
                        <div class="password-requirements mb-3">
                            Password must be at least 8 characters and include both letters and numbers.
                        </div>
                        <button type="submit" class="btn btn-primary w-100">Sign Up</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="../../assets/js/core/libs.min.js"></script>
<script src="../../assets/js/core/external.min.js"></script>
<script src="../../assets/js/hope-ui.js" defer></script>
</body>
</html>
