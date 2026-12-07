<?php
declare(strict_types=1);

/*
 * ParcelTrack - Module 3: delete proof-of-delivery photos 12 months after
 * the delivery outcome (Policy P3 - Personal Data Protection).
 *
 * Run from Command Prompt (it refuses to run from a browser):
 *   cd C:\xampp\htdocs\parceltrack
 *   C:\xampp\php\php.exe scripts\purge_old_proofs.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Access denied. Run this file using Command Prompt.');
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/delivery.php';

try {
    $stmt = $pdo->query(
        "SELECT d.proof_id, d.stored_name
         FROM delivery_proofs d
         JOIN parcels p ON p.parcel_id = d.parcel_id
         WHERE p.current_status IN ('Delivered', 'Failed')
           AND d.uploaded_at < DATE_SUB(NOW(), INTERVAL 12 MONTH)"
    );
    $old = $stmt->fetchAll();

    $deleted = 0;
    $delete = $pdo->prepare('DELETE FROM delivery_proofs WHERE proof_id = ?');

    foreach ($old as $row) {
        $path = proof_file_path($row['stored_name']);
        if ($path !== null && is_file($path) && !unlink($path)) {
            error_log('ParcelTrack purge: could not delete ' . $row['stored_name']);
            continue;
        }
        $delete->execute([$row['proof_id']]);
        $deleted++;
    }

    echo "Proof photo purge complete. Photos deleted this run: $deleted\n";
} catch (Throwable $e) {
    error_log('ParcelTrack proof purge failed: ' . $e->getMessage());
    echo "Purge failed. Check the server log.\n";
    exit(1);
}
