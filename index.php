<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/functions.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ParcelTrack — Secure Parcel Tracking</title>
    <link rel="stylesheet" href="assets/css/app.css">
    <style>
        .hero-section {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(135deg, #102d50 0%, #1a4077 100%);
            color: white;
            text-align: center;
            padding: 40px 20px;
        }
        .hero-content {
            max-width: 650px;
        }
        .hero-logo {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 12px;
            margin-bottom: 30px;
        }
        .hero-logo .mark {
            width: 50px;
            height: 50px;
            border-radius: 12px;
            background: rgba(255,255,255,0.12);
            display: grid;
            place-items: center;
            font-size: 26px;
        }
        .hero-logo span {
            font-size: 24px;
            font-weight: bold;
        }
        .hero-tag {
            display: inline-block;
            padding: 8px 18px;
            border-radius: 30px;
            border: 1px solid rgba(255,255,255,0.15);
            background: rgba(255,255,255,0.06);
            font-size: 12px;
            letter-spacing: 1.5px;
            margin-bottom: 30px;
        }
        .hero-content h1 {
            font-size: clamp(36px, 5vw, 52px);
            line-height: 1.15;
            margin-bottom: 20px;
        }
        .hero-content h1 span {
            color: #70a5ff;
        }
        .hero-content p {
            color: #c2d3e8;
            font-size: 17px;
            line-height: 1.7;
            margin-bottom: 45px;
        }
        .button-group {
            display: flex;
            flex-direction: column;
            gap: 16px;
            max-width: 340px;
            margin: 0 auto;
        }
        .btn-primary {
            background: #2563eb;
            color: white;
        }
        .btn-primary:hover {
            background: #1d4ed8;
        }
        .btn-secondary {
            background: white;
            color: #102d50;
        }
        .btn-secondary:hover {
            background: #f0f4ff;
        }
        .btn-outline {
            background: transparent;
            border: 2px solid rgba(255,255,255,0.25);
            color: white;
        }
        .btn-outline:hover {
            background: rgba(255,255,255,0.08);
        }
        footer {
            position: absolute;
            bottom: 25px;
            left: 0;
            right: 0;
            text-align: center;
            color: #7898bd;
            font-size: 12px;
        }
        @media (max-width: 480px) {
            .hero-content h1 { font-size: 30px; }
        }
    </style>
</head>
<body>
    <section class="hero-section">
        <div class="hero-content">
            <div class="hero-logo">
                <div class="mark">◇</div>
                <span>ParcelTrack</span>
            </div>
            <div class="hero-tag">SECURE PARCEL OPERATIONS</div>
            <h1>Delivering trust,<br><span>every step.</span></h1>
            <p>A secure, role-based parcel tracking platform built for modern logistics. Track your parcels, manage deliveries, and keep personal data safe.</p>
            
            <div class="button-group">
                <a href="track.php" class="btn btn-outline btn-block">🔍 Track a Parcel</a>
                <a href="login.php" class="btn btn-primary btn-block">🔒 Sign In</a>
                <a href="register.php" class="btn btn-secondary btn-block">✏️ Create Seller Account</a>
            </div>
        </div>
        <footer>© <?= date('Y') ?> ParcelTrack. Secure parcel management system.</footer>
    </section>
</body>
</html>
