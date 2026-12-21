<?php
declare(strict_types=1);

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';

if (empty($_SESSION['user']['user_id'])) {
    flash('error', 'Please sign in first.');
    redirect('login.php');
}

$userId = (int)$_SESSION['user']['user_id'];
$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf();

    $currentPassword = $_POST['current_password'] ?? '';
    $newPassword = $_POST['new_password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    if (
        !is_string($currentPassword) ||
        !is_string($newPassword) ||
        !is_string($confirmPassword)
    ) {
        $error = 'Invalid form submission.';
    }

    if ($error === '') {
        $stmt = $pdo->prepare(
            'SELECT password_hash FROM users WHERE user_id = ?'
        );

        $stmt->execute([$userId]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($currentPassword, $user['password_hash'])) {
            $error = 'Your current password is incorrect.';
        } elseif (!password_is_valid($newPassword)) {
            $error = 'Your new password must contain at least 10 characters, including letters and numbers.';
        } elseif ($newPassword !== $confirmPassword) {
            $error = 'Password confirmation does not match.';
        } elseif ($currentPassword === $newPassword) {
            $error = 'Your new password must be different from your current password.';
        } else {

            $newHash = password_hash($newPassword, PASSWORD_DEFAULT);

            try {

                $pdo->beginTransaction();

                $stmt = $pdo->prepare(
                    "UPDATE users
             SET password_hash = ?,
                 session_version = session_version + 1,
                 updated_at = CURRENT_TIMESTAMP
             WHERE user_id = ?"
                );

                $stmt->execute([$newHash, $userId]);

                if ($stmt->rowCount() !== 1) {
                    throw new RuntimeException('Password update failed.');
                }

                $stmt = $pdo->prepare(
                    "UPDATE password_resets
             SET used_at = NOW()
             WHERE user_id = ?
               AND used_at IS NULL"
                );

                $stmt->execute([$userId]);

                $pdo->commit();

                audit_log(
                    $pdo,
                    $userId,
                    'PASSWORD_CHANGED',
                    'user',
                    $userId,
                    'User changed password'
                );

                // Invalidate the old session
                $_SESSION = [];

                if (session_status() === PHP_SESSION_ACTIVE) {
                    session_destroy();
                }

                redirect('login.php');
            } catch (Throwable $e) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                error_log('Password change failed: ' . $e->getMessage());

                $error = 'Unable to change your password. Please try again.';
            }
        }
    }
}

$role = $_SESSION['user']['role'] ?? '';

$dashboard = $role === 'Admin'
    ? 'admin/dashboard.php'
    : ($role === 'Rider' ? 'rider/dashboard.php' : 'seller/dashboard.php');
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Change Password | ParcelTrack</title>
    <link rel="stylesheet" href="assets/css/app.css">
</head>

<body>

    <div style="max-width:700px;margin:60px auto;padding:20px;">

        <a href="<?= e($dashboard) ?>">← Back to dashboard</a>

        <div class="panel" style="margin-top:25px;">

            <div class="eyebrow">ACCOUNT SECURITY</div>
            <h1 style="margin:12px 0 25px;">Change password</h1>

            <?php if ($error): ?>
                <div class="alert error"><?= e($error) ?></div>
            <?php endif; ?>

            <?php if ($success): ?>
                <div class="alert success"><?= e($success) ?></div>
            <?php endif; ?>

            <form method="POST">

                <?= csrf_field() ?>

                <div class="form-group">
                    <label>Current password</label>
                    <input
                        class="field"
                        type="password"
                        name="current_password"
                        required>
                </div>

                <div class="form-group">
                    <label>New password</label>
                    <input
                        class="field"
                        type="password"
                        name="new_password"
                        required>
                    <div class="help-text">
                        Minimum 10 characters, including letters and numbers.
                    </div>
                </div>

                <div class="form-group">
                    <label>Confirm new password</label>
                    <input
                        class="field"
                        type="password"
                        name="confirm_password"
                        required>
                </div>

                <button class="btn" type="submit">
                    Update password
                </button>

            </form>

        </div>
    </div>
    <script src="assets/js/password-toggle.js"></script>

</body>

</html>
