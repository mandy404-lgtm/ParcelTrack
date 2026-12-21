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

$errors = [];

$name = '';
$phone = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf();

    // Retrieve form values safely
    $nameInput = $_POST['full_name'] ?? '';
    $phoneInput = $_POST['phone'] ?? '';
    $emailInput = $_POST['email'] ?? '';
    $passwordInput = $_POST['password'] ?? '';
    $confirmInput = $_POST['confirm_password'] ?? '';

    $name = is_string($nameInput) ? trim($nameInput) : '';
    $phone = is_string($phoneInput) ? trim($phoneInput) : '';
    $email = is_string($emailInput)
        ? strtolower(trim($emailInput))
        : '';

    $password = is_string($passwordInput) ? $passwordInput : '';
    $confirmPassword = is_string($confirmInput)
        ? $confirmInput
        : '';

    /*
    |--------------------------------------------------------------------------
    | M1-TC04 and M1-TC05: Full name validation
    |--------------------------------------------------------------------------
    */

    // Full name validation
    $nameLength = function_exists('mb_strlen')
        ? mb_strlen($name, 'UTF-8')
        : strlen($name);

    if ($name === '') {
        $errors[] = 'Please enter your full name.';
    } elseif ($nameLength > 100) {
        $errors[] = 'Full name must not exceed 100 characters.';
    } elseif (!preg_match('/^[a-zA-Z\s]+$/', $name)) {
        $errors[] = 'Full name may only contain letters and spaces. Numbers and special characters are not allowed.';
    }

    /*
    |--------------------------------------------------------------------------
    | M1-TC07: Phone validation
    |--------------------------------------------------------------------------
    */

    if (!preg_match('/^\d{10,11}$/', $phone)) {
        $errors[] = 'Phone number must contain 10 or 11 digits.';
    }

    /*
    |--------------------------------------------------------------------------
    | M1-TC02: Email validation
    |--------------------------------------------------------------------------
    */

    if (
        !filter_var($email, FILTER_VALIDATE_EMAIL) ||
        strlen($email) > 254
    ) {
        $errors[] = 'Please enter a valid email address.';
    }

    /*
    |--------------------------------------------------------------------------
    | M1-TC08 and M1-TC09: Password validation
    |--------------------------------------------------------------------------
    */

    if (!password_is_valid($password)) {
        $errors[] = 'Password must contain at least 10 characters, including letters and numbers.';
    }

    /*
    |--------------------------------------------------------------------------
    | M1-TC10: Password confirmation
    |--------------------------------------------------------------------------
    */

    if ($password !== $confirmPassword) {
        $errors[] = 'Password confirmation does not match.';
    }

    /*
    |--------------------------------------------------------------------------
    | M1-TC03: Duplicate email and account registration
    |--------------------------------------------------------------------------
    */

    if (empty($errors)) {

        try {

            // Check whether email already exists
            $checkEmail = $pdo->prepare(
                "SELECT user_id
     FROM users
     WHERE email = ?
     LIMIT 1"
            );

            $checkEmail->execute([$email]);

            $existingUser = $checkEmail->fetch(PDO::FETCH_ASSOC);

            if ($existingUser) {

                $errors[] = 'This email address is already registered.';
            } else {

                // Hash password securely
                $passwordHash = password_hash(
                    $password,
                    PASSWORD_DEFAULT
                );

                if ($passwordHash === false) {
                    throw new RuntimeException(
                        'Password hashing failed.'
                    );
                }

                // Insert Seller account
                $stmt = $pdo->prepare(
                    "INSERT INTO users
                    (full_name, phone, email, password_hash, role)
                    VALUES (?, ?, ?, ?, 'Seller')"
                );

                $stmt->execute([
                    $name,
                    $phone,
                    $email,
                    $passwordHash
                ]);

                $newUserId = (int) $pdo->lastInsertId();

                // Record account creation in audit log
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
            }
        } catch (PDOException $e) {

            // Check SQLSTATE and MySQL duplicate-entry error code
            $sqlState = (string) $e->getCode();
            $driverCode = isset($e->errorInfo[1])
                ? (int) $e->errorInfo[1]
                : 0;

            if ($sqlState === '23000' || $driverCode === 1062) {

                $errors[] = 'This email address is already registered.';
            } else {

                error_log(
                    'Registration database error. SQLSTATE: '
                        . $sqlState
                        . ' Driver code: '
                        . $driverCode
                        . ' Message: '
                        . $e->getMessage()
                );

                $errors[] = 'Unable to create your account. Please try again.';
            }
        } catch (Throwable $e) {

            error_log(
                'Registration error: ' . $e->getMessage()
            );

            $errors[] = 'Unable to create your account. Please try again.';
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

                <form method="POST" action="register.php" novalidate>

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
                            value="<?= e($name) ?>">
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
                            value="<?= e($phone) ?>">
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
                            value="<?= e($email) ?>">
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
