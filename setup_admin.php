<?php

declare(strict_types=1);

/*
 * ParcelTrack - First Admin Setup
 *
 * Run using Windows Command Prompt:
 *
 * cd C:\xampp\htdocs\parceltrack
 * C:\xampp\php\php.exe setup_admin.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Access denied. Run this file using Command Prompt.');
}

require_once __DIR__ . '/config/database.php';

echo "\n";
echo "====================================\n";
echo "     PARCELTRACK ADMIN SETUP\n";
echo "====================================\n\n";

echo "Enter administrator full name: ";
$name = trim(fgets(STDIN));

echo "Enter phone number: ";
$phone = preg_replace('/\D+/', '', trim(fgets(STDIN)));

echo "Enter email address: ";
$email = strtolower(trim(fgets(STDIN)));

echo "Enter password: ";
$password = trim(fgets(STDIN));

if (
    $name === '' ||
    mb_strlen($name) > 100 ||
    !preg_match('/^\d{10,11}$/', $phone) ||
    !filter_var($email, FILTER_VALIDATE_EMAIL) ||
    strlen($email) > 254 ||
    strlen($password) < 10 ||
    !preg_match('/[A-Za-z]/', $password) ||
    !preg_match('/[0-9]/', $password)
) {
    exit("\nInvalid details. Password must contain at least
10 characters, including letters and numbers.
Admin account was not created.\n");
}

$count = (int)$pdo->query(
    "SELECT COUNT(*) FROM users WHERE role = 'Admin'"
)->fetchColumn();

if ($count > 0) {
    exit("\nAn Admin account already exists. Setup cancelled.\n");
}

try {

    $stmt = $pdo->prepare(
        "INSERT INTO users
        (full_name, phone, email, password_hash, role)
        VALUES (?, ?, ?, ?, 'Admin')"
    );

    $stmt->execute([
        $name,
        $phone,
        $email,
        password_hash($password, PASSWORD_DEFAULT)
    ]);

    echo "\nAdmin account created successfully!\n";
    echo "You can now log in at:\n";
    echo "http://localhost/parceltrack/login.php\n\n";
} catch (PDOException $e) {

    echo "\nUnable to create Admin account.\n";
    error_log($e->getMessage());
    echo "Please check the database configuration and try again.\n";
}
