<?php
declare(strict_types=1);

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
/*
 * Module 3 - Streams a proof-of-delivery photo to an Admin.
 *
 * Photos are stored OUTSIDE the web root, so the only way to see one is
 * through this script, which checks the Admin role on every request.
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/delivery.php';

require_role('Admin');

function proof_not_found(): never
{
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    exit('Photo not found.');
}

$parcelId = filter_input(INPUT_GET, 'parcel_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$parcelId) {
    proof_not_found();
}

try {
    $stmt = $pdo->prepare(
        'SELECT stored_name, mime_type
         FROM delivery_proofs
         WHERE parcel_id = ?
         LIMIT 1'
    );
    $stmt->execute([$parcelId]);
    $proof = $stmt->fetch();
} catch (PDOException $e) {
    error_log('ParcelTrack view proof failed: ' . $e->getMessage());
    proof_not_found();
}

if (!$proof || !in_array($proof['mime_type'], ['image/jpeg', 'image/png'], true)) {
    proof_not_found();
}

try {
    $path = proof_file_path($proof['stored_name']);
} catch (Throwable $e) {
    error_log('ParcelTrack proof folder problem: ' . $e->getMessage());
    proof_not_found();
}

if ($path === null || !is_file($path) || !is_readable($path)) {
    error_log('ParcelTrack proof file missing for parcel ' . $parcelId);
    proof_not_found();
}

// Safe headers: fixed content type, no MIME sniffing, no script execution, private cache only.
header('Content-Type: ' . $proof['mime_type']);
header('Content-Length: ' . (string)filesize($path));
header('Content-Disposition: inline; filename="proof-' . $parcelId . '.' . pathinfo($path, PATHINFO_EXTENSION) . '"');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; img-src 'self'");
header('Cache-Control: private, no-store');

readfile($path);
exit;
