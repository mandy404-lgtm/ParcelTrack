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

    if ($name === '' || mb_strlen($name) > 100) {
        $errors[] = 'Please enter a valid recipient name (maximum 100 characters).';
    }

    if (!preg_match('/^[0-9]{10,11}$/', $phone)) {
        $errors[] = 'Please enter a valid phone number (10 to 11 digits).';
    }

    if ($address === '' || mb_strlen($address) > 255) {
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