<?php

declare(strict_types=1);

/*
 * ParcelTrack - 12-month personal data anonymisation
 *
 * Run from Command Prompt:
 *   cd C:\xampp\htdocs\parceltrack
 *   C:\xampp\php\php.exe scripts\anonymise.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Access denied. Run this file using Command Prompt.');
}

require_once __DIR__ . '/../config/database.php';

try {
    $before = (int)$pdo->query(
        'SELECT COUNT(*) FROM parcels WHERE personal_data_anonymised_at IS NOT NULL'
    )->fetchColumn();

    $pdo->exec('CALL anonymise_old_parcel_data()');

    $after = (int)$pdo->query(
        'SELECT COUNT(*) FROM parcels WHERE personal_data_anonymised_at IS NOT NULL'
    )->fetchColumn();

    $count = $after - $before;
    error_log('ParcelTrack anonymise run completed. Anonymised parcels: ' . $count);
    echo "Anonymisation complete. Parcels anonymised this run: " . $count . "\n";

} catch (PDOException $e) {
    error_log('ParcelTrack anonymisation failed: ' . $e->getMessage());
    echo "Anonymisation failed. Check the server log.\n";
    exit(1);
}