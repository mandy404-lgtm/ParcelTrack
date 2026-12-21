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

$message = '';

/**
 * Build a reset URL using the current request scheme.
 *
 * HTTPS is required in production.
 */
function get_reset_base_url(): string
{
    $host = $_SERVER['HTTP_HOST'] ?? '';

    // Reject unexpected host values.
    if (
        !preg_match(
            '/^(localhost|127\.0\.0\.1|\[[0-9a-fA-F:]+\]|[a-zA-Z0-9.-]+)(:\d{1,5})?$/',
            $host
        )
    ) {
        throw new RuntimeException('Invalid application host.');
    }

    $isHttps = (
        !empty($_SERVER['HTTPS']) &&
        strtolower((string)$_SERVER['HTTPS']) !== 'off'
    );

    $isLocalhost = (
        str_starts_with($host, 'localhost') ||
        str_starts_with($host, '127.0.0.1')
    );

    if (!$isHttps && !$isLocalhost) {
        throw new RuntimeException(
            'HTTPS is required for password reset links.'
        );
    }

    $scheme = $isHttps ? 'https' : 'http';

    $folder = rtrim(
        str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')),
        '/'
    );

    return $scheme . '://' . $host . $folder;
}

/**
 * Check whether a reset request is rate-limited.
 *
 * Maximum:
 * - 3 requests per email per hour.
 * - 10 requests per IP address per hour.
 */
function reset_request_is_limited(
    PDO $pdo,
    string $emailHash,
    string $ipHash
): bool {

    $stmt = $pdo->prepare(
        'SELECT COUNT(*)
         FROM password_reset_requests
         WHERE email_hash = ?
           AND requested_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)'
    );

    $stmt->execute([$emailHash]);

    $emailRequests = (int)$stmt->fetchColumn();

    $stmt = $pdo->prepare(
        'SELECT COUNT(*)
         FROM password_reset_requests
         WHERE ip_hash = ?
           AND requested_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)'
    );

    $stmt->execute([$ipHash]);

    $ipRequests = (int)$stmt->fetchColumn();

    return $emailRequests >= 3 || $ipRequests >= 10;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf();

    $email = strtolower(trim($_POST['email'] ?? ''));

    // Always return the same public response.
    $message = 'If an active account matches that email address, reset instructions have been sent. Please check your email and spam folder.';

    if (
        strlen($email) <= 254 &&
        filter_var($email, FILTER_VALIDATE_EMAIL)
    ) {


        try {


            $emailHash = hash('sha256', $email);

            $ipHash = ip_hash();


            if (
                !reset_request_is_limited(
                    $pdo,
                    $emailHash,
                    $ipHash
                )
            ) {


                // Record the request regardless of whether
                // an account exists.
                $stmt = $pdo->prepare(
                    'INSERT INTO password_reset_requests
                    (email_hash, ip_hash, requested_at)
                    VALUES (?, ?, NOW())'
                );


                $stmt->execute([
                    $emailHash,
                    $ipHash
                ]);


                $stmt = $pdo->prepare(
                    "SELECT user_id, email
                     FROM users
                     WHERE email = ?
                       AND account_status = 'Active'
                     LIMIT 1"
                );


                $stmt->execute([$email]);


                $user = $stmt->fetch(PDO::FETCH_ASSOC);


                if ($user) {


                    $token = bin2hex(random_bytes(32));


                    $tokenHash = hash('sha256', $token);


                    // Remove previous reset tokens for this user.
                    $stmt = $pdo->prepare(
                        'DELETE FROM password_resets
                         WHERE user_id = ?'
                    );


                    $stmt->execute([
                        (int)$user['user_id']
                    ]);


                    // Create a new reset token valid for 30 minutes.
                    $stmt = $pdo->prepare(
                        'INSERT INTO password_resets
                        (user_id, token_hash, expires_at)
                        VALUES (
                            ?,
                            ?,
                            DATE_ADD(NOW(), INTERVAL 30 MINUTE)
                        )'
                    );


                    $stmt->execute([
                        (int)$user['user_id'],
                        $tokenHash
                    ]);


                    audit_log(
                        $pdo,
                        (int)$user['user_id'],
                        'PASSWORD_RESET_REQUESTED',
                        'user',
                        (int)$user['user_id'],
                        'Password reset requested'
                    );


                    $resetLink = get_reset_base_url()
                        . '/reset_password.php?token='
                        . urlencode($token);


                    $subject = 'ParcelTrack Password Reset';


                    $body = "A password reset was requested for your account.\n\n";
                    $body .= "Open this link within 30 minutes:\n";
                    $body .= $resetLink . "\n\n";
                    $body .= "If you did not request this, ignore this email.";


                    $headers = [
                        'From: ParcelTrack <no-reply@yourdomain.com>',
                        'Content-Type: text/plain; charset=UTF-8',
                        'X-Mailer: PHP/' . phpversion()
                    ];


                    $sent = mail(
                        $user['email'],
                        $subject,
                        $body,
                        implode("\r\n", $headers)
                    );


                    if (!$sent) {


                        error_log(
                            'ParcelTrack password reset email could not be sent.'
                        );
                    }
                }
            }
        } catch (Throwable $exception) {


            error_log(
                'ParcelTrack forgot password error: ' .
                    $exception->getMessage()
            );
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password | ParcelTrack</title>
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

                <div class="brand-tag">ACCOUNT RECOVERY</div>

                <h2>
                    Access restored,<br>
                    <span>securely.</span>
                </h2>

                <p>
                    We'll help you get back to managing your parcel operations.
                </p>

            </div>

            <div class="brand-footer">
                SECURE SOFTWARE DEVELOPMENT · PARCELTRACK
            </div>

        </section>

        <main class="auth-main">

            <div class="auth-card">

                <div class="eyebrow">PASSWORD RECOVERY</div>

                <h1>Forgot password?</h1>

                <p class="muted auth-subtitle">
                    Enter your registered email address to receive reset instructions.
                </p>

                <?php if ($message): ?>

                    <div class="alert success">
                        <?= e($message) ?>
                    </div>

                <?php endif; ?>

                <form method="POST">

                    <?= csrf_field() ?>

                    <div class="form-group">

                        <label for="email">Email address</label>

                        <input
                            class="field"
                            id="email"
                            type="email"
                            name="email"
                            maxlength="254"
                            placeholder="you@company.com"
                            autocomplete="email"
                            required>

                    </div>

                    <button class="btn btn-block" type="submit">
                        Send reset instructions
                    </button>

                </form>

                <div class="auth-bottom">
                    <a href="login.php">← Back to sign in</a>
                </div>

            </div>

        </main>

        <div class="auth-copyright">
            © <?= date('Y') ?> ParcelTrack. Secure parcel management system.
        </div>

    </div>

</body>

</html>
