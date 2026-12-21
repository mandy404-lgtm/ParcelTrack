<?php
declare(strict_types=1);

// Security headers
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';

$token = $_GET['token'] ?? $_POST['token'] ?? '';

$error = '';
$success = '';
$reset = null;

if (preg_match('/^[a-f0-9]{64}$/', $token)) {

    $stmt = $pdo->prepare(
        'SELECT pr.reset_id, pr.user_id
         FROM password_resets pr
         JOIN users u ON u.user_id = pr.user_id
         WHERE pr.token_hash = ?
         AND pr.used_at IS NULL
         AND pr.expires_at > NOW()
         AND u.account_status = "Active"
         LIMIT 1'
    );

    $stmt->execute([hash('sha256', $token)]);
    $reset = $stmt->fetch();
}


if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';
    $postedToken = $_POST['token'] ?? '';

    if (
        !is_string($password) ||
        !is_string($confirmPassword) ||
        !is_string($postedToken) ||
        !preg_match('/^[a-f0-9]{64}$/', $postedToken)
    ) {
        $error = 'Invalid password reset request.';
    } elseif (!password_is_valid($password)) {
        $error = 'Password must contain at least 10 characters, including letters and numbers.';
    } elseif ($password !== $confirmPassword) {
        $error = 'Password confirmation does not match.';
    } else {
        try {
            $pdo->beginTransaction();

            $tokenHash = hash('sha256', $postedToken);

            // Lock the token row so another request cannot
            // successfully use it at the same time.
            $stmt = $pdo->prepare(
                "SELECT reset_id, user_id
                 FROM password_resets
                 WHERE token_hash = ?
                   AND used_at IS NULL
                   AND expires_at > NOW()
                 LIMIT 1
                 FOR UPDATE"
            );

            $stmt->execute([$tokenHash]);
            $resetRow = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$resetRow) {
                throw new RuntimeException('Invalid or expired reset token.');
            }

            // Confirm that the account is still active.
            $stmt = $pdo->prepare(
                "SELECT user_id
                 FROM users
                 WHERE user_id = ?
                   AND account_status = 'Active'
                 LIMIT 1"
            );
            $stmt->execute([(int)$resetRow['user_id']]);

            if (!$stmt->fetch()) {
                throw new RuntimeException('Account is not active.');
            }

            $stmt = $pdo->prepare(
                "UPDATE users
                 SET password_hash = ?,
                     failed_login_attempts = 0,
                     locked_until = NULL,
                     session_version = session_version + 1,
                     updated_at = CURRENT_TIMESTAMP
                 WHERE user_id = ?"
            );

            $stmt->execute([
                password_hash($password, PASSWORD_DEFAULT),
                (int)$resetRow['user_id']
            ]);

            if ($stmt->rowCount() !== 1) {
                throw new RuntimeException('Password update failed.');
            }

            // Mark only this token as used.
            $stmt = $pdo->prepare(
                "UPDATE password_resets
                 SET used_at = NOW()
                 WHERE reset_id = ?
                   AND used_at IS NULL"
            );

            $stmt->execute([(int)$resetRow['reset_id']]);

            if ($stmt->rowCount() !== 1) {
                throw new RuntimeException('Token could not be consumed.');
            }

            $pdo->commit();

            audit_log(
                $pdo,
                (int)$resetRow['user_id'],
                'PASSWORD_RESET_COMPLETED',
                'user',
                (int)$resetRow['user_id'],
                'Password reset completed'
            );

            $success = 'Password reset successfully. You can now sign in.';
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log('Password reset failed: ' . $e->getMessage());
            $error = 'Unable to reset your password. Please try again.';
        }
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password | ParcelTrack</title>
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
                <div class="brand-tag">SECURE ACCOUNT</div>

                <h2>
                    A stronger password,<br>
                    <span>a safer account.</span>
                </h2>

                <p>
                    Choose a new password to secure your ParcelTrack account.
                </p>
            </div>

            <div class="brand-footer">
                SECURE SOFTWARE DEVELOPMENT · PARCELTRACK
            </div>

        </section>

        <main class="auth-main">

            <div class="auth-card">

                <div class="eyebrow">RESET PASSWORD</div>

                <h1>Set new password</h1>

                <p class="muted auth-subtitle">
                    Choose a new password for your account.
                </p>

                <?php if ($error): ?>
                    <div class="alert error"><?= e($error) ?></div>
                <?php endif; ?>

                <?php if ($success): ?>
                    <div class="alert success">
                        <?= e($success) ?>
                        <a href="login.php">Sign in</a>
                    </div>
                <?php endif; ?>

                <?php if (!$success && $reset): ?>

                    <form method="POST">

                        <?= csrf_field() ?>

                        <input
                            type="hidden"
                            name="token"
                            value="<?= e($token) ?>">

                        <div class="form-group">
                            <label>New password</label>
                            <input
                                class="field"
                                type="password"
                                name="password"
                                required>
                        </div>

                        <div class="form-group">
                            <label>Confirm new password</label>
                            <input
                                class="field"
                                type="password"
                                name="confirm_password"
                                required>
                        </div>

                        <button class="btn btn-block" type="submit">
                            Reset password
                        </button>

                    </form>

                <?php elseif (!$success && !$error): ?>

                    <div class="alert error">
                        This reset link is invalid or has expired.
                    </div>

                <?php endif; ?>

                <div class="auth-bottom">
                    <a href="login.php">Back to sign in</a>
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
