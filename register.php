<?php

declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf();

    $name = trim($_POST['full_name'] ?? '');
    $phone = preg_replace('/\D+/', '', $_POST['phone'] ?? '');
    $email = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    if ($name === '' || mb_strlen($name) > 100) {
        $errors[] = 'Please enter your full name.';
    }

    if (!preg_match('/^\d{10,11}$/', $phone)) {
        $errors[] = 'Phone number must contain 10 or 11 digits.';
    }

    if (
        !filter_var($email, FILTER_VALIDATE_EMAIL) ||
        strlen($email) > 254
    ) {
        $errors[] = 'Please enter a valid email address.';
    }

    if (!password_is_valid($password)) {
        $errors[] = 'Password must contain at least 10 characters, including letters and numbers.';
    }

    if ($password !== $confirmPassword) {
        $errors[] = 'Password confirmation does not match.';
    }

    if (empty($errors)) {

        try {

            $stmt = $pdo->prepare(
                "INSERT INTO users
                (full_name, phone, email, password_hash, role)
                VALUES (?, ?, ?, ?, 'Seller')"
            );

            $stmt->execute([
                $name,
                $phone,
                $email,
                password_hash($password, PASSWORD_DEFAULT)
            ]);

            $newUserId = (int)$pdo->lastInsertId();

            audit_log(
                $pdo,
                $newUserId,
                'USER_CREATED',
                'user',
                $newUserId,
                'Seller registered an account'
            );

            flash(
                'success',
                'Your seller account has been created. Please sign in.'
            );

            redirect('login.php');
        } catch (PDOException $e) {

            if ($e->getCode() === '23000') {
                $errors[] = 'This email address is already registered.';
            } else {
                error_log($e->getMessage());
                $errors[] = 'Unable to create your account. Please try again.';
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Seller Registration | ParcelTrack</title>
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
                    SECURE PARCEL OPERATIONS
                </div>

                <h2>
                    Start shipping<br>
                    <span>with confidence.</span>
                </h2>

                <p>
                    Create your seller account to manage
                    and monitor your parcel operations.
                </p>

            </div>

            <div class="brand-footer">
                SECURE SOFTWARE DEVELOPMENT · PARCELTRACK
            </div>

        </section>

        <main class="auth-main">

            <div class="auth-card">

                <div class="eyebrow">SELLER REGISTRATION</div>

                <h1>Create account</h1>

                <p class="muted auth-subtitle">
                    Register to start managing your parcels.
                </p>

                <?php foreach ($errors as $error): ?>
                    <div class="alert error">
                        <?= e($error) ?>
                    </div>
                <?php endforeach; ?>

                <form method="POST" action="register.php">

                    <?= csrf_field() ?>

                    <div class="form-group">
                        <label for="full_name">Full name</label>

                        <input
                            class="field"
                            type="text"
                            id="full_name"
                            name="full_name"
                            maxlength="100"
                            required
                            value="<?= e($_POST['full_name'] ?? '') ?>">
                    </div>

                    <div class="form-group">
                        <label for="phone">Phone number</label>

                        <input
                            class="field"
                            type="tel"
                            id="phone"
                            name="phone"
                            pattern="[0-9]{10,11}"
                            maxlength="11"
                            placeholder="e.g. 0123456789"
                            required
                            value="<?= e($_POST['phone'] ?? '') ?>">
                    </div>

                    <div class="form-group">
                        <label for="email">Email address</label>

                        <input
                            class="field"
                            type="email"
                            id="email"
                            name="email"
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
                            required>

                        <div class="help-text">
                            At least 10 characters, including letters and numbers.
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="confirm_password">
                            Confirm password
                        </label>

                        <input
                            class="field"
                            type="password"
                            id="confirm_password"
                            name="confirm_password"
                            required>
                    </div>

                    <button class="btn btn-block" type="submit">
                        Create seller account
                    </button>

                </form>

                <div class="auth-bottom">
                    Already registered?
                    <a href="login.php"><b>Sign in</b></a>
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