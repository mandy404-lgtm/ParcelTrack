<?php

declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';

if (!empty($_SESSION['user']['user_id'])) {
    $role = $_SESSION['user']['role'];

    if ($role === 'Admin') {
        redirect('admin/dashboard.php');
    } elseif ($role === 'Rider') {
        redirect('rider/dashboard.php');
    } else {
        redirect('seller/dashboard.php');
    }
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $emailInput = $_POST['email'] ?? '';
    $password = $_POST['password'] ?? '';

    $email = is_string($emailInput)
        ? strtolower(trim($emailInput))
        : '';

    if (!is_string($password)) {
        $password = '';
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
        $error = 'Please enter a valid email address and password.';
    } else {
        $stmt = $pdo->prepare(
            'SELECT * FROM users WHERE email = ? LIMIT 1'
        );
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if (!$user) {
            audit_log(
                $pdo,
                null,
                'LOGIN_FAILED',
                'user',
                null,
                'Unknown email attempted login'
            );

            $error = 'The email or password is incorrect.';
        } elseif ($user['account_status'] !== 'Active') {

            audit_log(
                $pdo,
                (int)$user['user_id'],
                'LOGIN_FAILED',
                'user',
                (int)$user['user_id'],
                'Login attempted on disabled account'
            );

            $error = 'The email or password is incorrect.';
        } elseif (
            !empty($user['locked_until']) &&
            strtotime($user['locked_until']) > time()
        ) {
            $error = 'Your account is temporarily locked. Please try again later.';
        } elseif (!password_verify($password, $user['password_hash'])) {

            $attempts = (int)$user['failed_login_attempts'] + 1;

            if ($attempts >= 5) {
                $lockedUntil = date(
                    'Y-m-d H:i:s',
                    time() + 900
                );

                $pdo->prepare(
                    'UPDATE users
                     SET failed_login_attempts = 0,
                         locked_until = ?,
                         updated_at = CURRENT_TIMESTAMP
                     WHERE user_id = ?'
                )->execute([
                    $lockedUntil,
                    $user['user_id']
                ]);

                $error = 'Too many failed attempts. Your account is locked for 15 minutes.';
            } else {
                $pdo->prepare(
                    'UPDATE users
                     SET failed_login_attempts = ?,
                         updated_at = CURRENT_TIMESTAMP
                     WHERE user_id = ?'
                )->execute([
                    $attempts,
                    $user['user_id']
                ]);

                $error = 'The email or password is incorrect.';
            }

            audit_log(
                $pdo,
                (int)$user['user_id'],
                'LOGIN_FAILED',
                'user',
                (int)$user['user_id'],
                'Incorrect password'
            );
        } else {

            $pdo->prepare(
                'UPDATE users
                 SET failed_login_attempts = 0,
                     locked_until = NULL,
                     updated_at = CURRENT_TIMESTAMP
                 WHERE user_id = ?'
            )->execute([$user['user_id']]);

            session_regenerate_id(true);

            $_SESSION['user'] = [
                'user_id' => (int)$user['user_id'],
                'full_name' => $user['full_name'],
                'email' => $user['email'],
                'role' => $user['role']
            ];

            audit_log(
                $pdo,
                (int)$user['user_id'],
                'LOGIN_SUCCESS',
                'user',
                (int)$user['user_id'],
                'User logged in successfully'
            );

            if ($user['role'] === 'Admin') {
                redirect('admin/dashboard.php');
            } elseif ($user['role'] === 'Rider') {
                redirect('rider/dashboard.php');
            } else {
                redirect('seller/dashboard.php');
            }
        }
    }
}

$flashMessage = get_flash();
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login | ParcelTrack</title>
    <link rel="stylesheet" href="assets/css/app.css">
</head>

<body>

    <div class="auth-layout">

        <section class="auth-brand">

            <a class="brand" href="login.php">
                <span class="brand-mark">◇</span>
                ParcelTrack
            </a>

            <div class="brand-content">

                <div class="brand-tag">
                    ♧ &nbsp; SECURE PARCEL OPERATIONS
                </div>

                <h2>
                    Delivering trust,<br>
                    <span>every step.</span>
                </h2>

                <p>
                    A secure, role-based parcel tracking platform
                    built for modern logistics teams.
                </p>

                <div class="brand-stats">
                    <div>
                        <strong>24/7</strong>
                        <span>Tracking access</span>
                    </div>

                    <div>
                        <strong>100%</strong>
                        <span>Role protected</span>
                    </div>
                </div>

            </div>

            <div class="brand-footer">
                SECURE SOFTWARE DEVELOPMENT · PARCELTRACK
            </div>

        </section>

        <main class="auth-main">

            <div class="auth-card">

                <div class="eyebrow">SECURE ACCESS</div>

                <h1>Welcome back</h1>

                <p class="muted auth-subtitle">
                    Sign in to manage your parcel operations.
                </p>

                <?php if ($flashMessage): ?>
                    <div class="alert <?= e($flashMessage['type']) ?>">
                        <?= e($flashMessage['message']) ?>
                    </div>
                <?php endif; ?>

                <?php if ($error): ?>
                    <div class="alert error">
                        <?= e($error) ?>
                    </div>
                <?php endif; ?>

                <form method="POST" action="login.php">

                    <?= csrf_field() ?>

                    <div class="form-group">
                        <label for="email">Email address</label>

                        <input
                            class="field"
                            type="email"
                            id="email"
                            name="email"
                            placeholder="you@company.com"
                            maxlength="254"
                            required
                            value="<?= e($_POST['email'] ?? '') ?>">
                    </div>

                    <div class="form-group">
                        <label for="password">Password</label>

                        <input
                            class="field"
                            type="password"
                            id="password"
                            name="password"
                            placeholder="Enter your password"
                            required>
                    </div>

                    <div class="auth-options">
                        <span></span>
                        <a href="forgot_password.php">
                            Forgot password?
                        </a>
                    </div>

                    <button class="btn btn-block" type="submit">
                        Sign in securely &nbsp; ›
                    </button>

                </form>

                <div class="auth-bottom">
                    New seller?
                    <a href="register.php">
                        <b>Create an account</b>
                    </a>
                </div>

                <div class="auth-bottom" style="margin-top:12px;">
                    Have a tracking number?
                    <a href="track.php"><b>Track a parcel</b></a>
                </div>

            </div>

        </main>

        <div class="auth-copyright">
            © <?= date('Y') ?> ParcelTrack. Secure parcel management system.
        </div>

    </div>
    <script src="assets/js/password-toggle.js"></script>

</body>

</html>
