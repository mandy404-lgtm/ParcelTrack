<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/tracking.php';

require_role('Seller');

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header('Cache-Control: private, no-store, no-cache, must-revalidate');
header('Pragma: no-cache');

$sellerId = (int)$_SESSION['user']['user_id'];
$parcelId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

$parcel = null;
$dbError = false;

if ($parcelId && $parcelId > 0) {
    try {
        // Ownership check: parcel must belong to the logged-in Seller
        $stmt = $pdo->prepare(
            'SELECT parcel_id, tracking_number
             FROM parcels
             WHERE parcel_id = ? AND seller_id = ?
             LIMIT 1'
        );
        $stmt->execute([$parcelId, $sellerId]);
        $parcel = $stmt->fetch();
    } catch (PDOException $e) {
        error_log('ParcelTrack parcel_created failed: ' . $e->getMessage());
        $dbError = true;
    }
}

if (!$parcel) {
    if ($dbError) {
        http_response_code(500);
        page_header('Service unavailable', 'register');
        seller_nav();
        echo '<section class="panel"><div class="alert error">Unable to load parcel details right now. Please try again later.</div></section>';
        page_footer();
        exit;
    }
    if ($parcelId && $parcelId > 0) {
        audit_log($pdo, $sellerId, 'PARCEL_ACCESS_DENIED', 'parcel', $parcelId,
                  'Seller requested a parcel that is not theirs or does not exist');
    }
    http_response_code(404);
    page_header('Parcel not found', 'register');
    seller_nav();
    echo '<section class="panel"><p>Parcel not found.</p></section>';
    page_footer();
    exit;
}

page_header('Parcel registered', 'register');
seller_nav();
?>

<section class="panel form-narrow">

    <div class="alert success">Your parcel has been registered successfully.</div>

    <h2>Tracking number</h2>

    <p style="font-size:28px;font-weight:bold;letter-spacing:1px;margin:15px 0;">
        <?= e($parcel['tracking_number']) ?>
    </p>

    <p class="muted" style="margin-bottom:20px;">
        Share this number with your recipient. They can use it on the public tracking page.
    </p>

    <a class="btn" href="parcel_detail.php?id=<?= (int)$parcel['parcel_id'] ?>">View parcel details</a>
    &nbsp;
    <a href="register_parcel.php">Register another parcel</a>

</section>

<?php page_footer(); ?>