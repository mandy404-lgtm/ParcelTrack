<?php

declare(strict_types=1);

require_once __DIR__ . '/functions.php';

/* Fallback until Chuah's ip_hash() is merged. Safe to keep. */
if (!function_exists('ip_hash')) {
    function ip_hash(): string
    {
        static $key = null;

        if ($key === null) {
            $config = require __DIR__ . '/../config/database.local.php';
            $key = $config['hmac_key'] ?? '';
            if ($key === '') {
                throw new RuntimeException('HMAC key is not configured.');
            }
        }

        return hash_hmac('sha256', $_SERVER['REMOTE_ADDR'] ?? 'unknown', $key);
    }
}

/**
 * Tracking number: KC + 12 uppercase alphanumeric characters,
 * from random_bytes (no modulo bias: bytes >= 252 are discarded).
 */
function generate_tracking_number(): string
{
    $chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
    $result = '';

    while (strlen($result) < 12) {
        $byte = ord(random_bytes(1));
        if ($byte < 252) {               // 252 = 36 * 7
            $result .= $chars[$byte % 36];
        }
    }

    return 'KC' . $result;
}

/**
 * Server-side validation of parcel input.
 * Returns [array $errors, array $clean].
 */
function validate_parcel_input(array $input): array
{
    $errors = [];

    $name    = is_string($input['recipient_name'] ?? null) ? trim($input['recipient_name']) : '';
    $phone   = is_string($input['recipient_phone'] ?? null) ? $input['recipient_phone'] : '';
    $address = is_string($input['delivery_address'] ?? null) ? trim($input['delivery_address']) : '';
    $weight  = is_string($input['weight_kg'] ?? null) ? trim($input['weight_kg']) : '';

    // Allow spaces and hyphens only, then digits must be 10-11
    $phone = str_replace([' ', '-'], '', $phone);

    if ($name === '' || mb_strlen($name, 'UTF-8') > 100 || preg_match('/[\x00-\x1F\x7F]/', $name) === 1) {
        $errors[] = 'Please enter a valid recipient name (maximum 100 characters).';
    }

    if (!preg_match('/^[0-9]{10,11}$/', $phone)) {
        $errors[] = 'Please enter a valid phone number (10 to 11 digits).';
    }

    if ($address === '' || mb_strlen($address, 'UTF-8') > 255 || preg_match('/[\x00-\x1F\x7F]/', $address) === 1) {
        $errors[] = 'Please enter a valid delivery address (maximum 255 characters).';
    }

    if (
        !preg_match('/^[0-9]{1,3}(\.[0-9]{1,2})?$/', $weight)
        || (float)$weight <= 0
        || (float)$weight > 70
    ) {
        $errors[] = 'Please enter a valid weight (more than 0 and at most 70 kg).';
    }

    return [$errors, [
        'recipient_name'   => $name,
        'recipient_phone'  => $phone,
        'delivery_address' => $address,
        'weight_kg'        => $weight,
    ]];
}

/**
 * Small navigation bar for Seller pages.
 */
function seller_nav(): void
{
    echo '<p style="margin-bottom:20px;">'
        . '<a href="register_parcel.php">＋ Register parcel</a> &nbsp;|&nbsp; '
        . '<a href="my_parcels.php">My parcels</a>'
        . '</p>';
}

/**
 * Public tracking rate limit: max 10 lookups per minute per IP.
 * On the 11th lookup the IP is blocked for 5 minutes.
 * Returns true if the lookup is allowed, false if blocked.
 * Uses the database clock (NOW()) so PHP and MySQL time zones cannot disagree.
 */
function tracking_lookup_allowed(PDO $pdo): bool
{
    $ipHash = ip_hash();
    $newBlock = false;

    try {
        $pdo->beginTransaction();

        // Make sure a row exists, then lock it so concurrent requests cannot skip the count
        $pdo->prepare(
            'INSERT IGNORE INTO tracking_rate_limit
             (ip_hash, lookup_count, window_started_at)
             VALUES (?, 0, NOW())'
        )->execute([$ipHash]);

        $stmt = $pdo->prepare(
            'SELECT lookup_count,
                    (blocked_until IS NOT NULL AND blocked_until > NOW()) AS is_blocked,
                    (window_started_at <= DATE_SUB(NOW(), INTERVAL 1 MINUTE)) AS window_expired
             FROM tracking_rate_limit
             WHERE ip_hash = ?
             FOR UPDATE'
        );
        $stmt->execute([$ipHash]);
        $row = $stmt->fetch();

        if ((int)$row['is_blocked'] === 1) {
            $pdo->commit();
            return false;
        }

        if ((int)$row['window_expired'] === 1) {
            // New one-minute window
            $pdo->prepare(
                'UPDATE tracking_rate_limit
                 SET lookup_count = 1, window_started_at = NOW(), blocked_until = NULL
                 WHERE ip_hash = ?'
            )->execute([$ipHash]);
            $allowed = true;
        } elseif ((int)$row['lookup_count'] >= 10) {
            // 11th lookup inside the window: block for 5 minutes
            $pdo->prepare(
                'UPDATE tracking_rate_limit
                 SET blocked_until = DATE_ADD(NOW(), INTERVAL 5 MINUTE)
                 WHERE ip_hash = ?'
            )->execute([$ipHash]);
            $allowed = false;
            $newBlock = true;
        } else {
            $pdo->prepare(
                'UPDATE tracking_rate_limit
                 SET lookup_count = lookup_count + 1
                 WHERE ip_hash = ?'
            )->execute([$ipHash]);
            $allowed = true;
        }

        $pdo->commit();

    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('ParcelTrack rate limit failed: ' . $e->getMessage());
        throw $e;   // the page shows a generic error and fails closed
    }

    if ($newBlock) {
        // Logged once, when the block starts, so the log is not flooded
        audit_log($pdo, null, 'TRACKING_RATE_LIMITED', null, null,
                  'Public tracking lookups blocked for 5 minutes');
    }

    return $allowed;
}