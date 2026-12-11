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
$history = [];
$dbError = false;

if ($parcelId && $parcelId > 0) {
    try {
        // Ownership check: parcel must belong to the logged-in Seller
        $stmt = $pdo->prepare(
            'SELECT parcel_id, tracking_number, recipient_name, recipient_phone,
                    delivery_address, weight_kg, current_status, created_at
             FROM parcels
             WHERE parcel_id = ? AND seller_id = ?
             LIMIT 1'
        );
        $stmt->execute([$parcelId, $sellerId]);
        $parcel = $stmt->fetch();

        if ($parcel) {
            $stmt = $pdo->prepare(
                'SELECT status, changed_at
                 FROM parcel_status_history
                 WHERE parcel_id = ?
                 ORDER BY changed_at ASC, history_id ASC'
            );
            $stmt->execute([$parcelId]);
            $history = $stmt->fetchAll();
        }
    } catch (PDOException $e) {
        error_log('ParcelTrack parcel_detail failed: ' . $e->getMessage());
        $parcel = null;
        $dbError = true;
    }
}

if (!$parcel) {
    if ($dbError) {
        http_response_code(500);
        page_header('Service unavailable', 'parcels');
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
    page_header('Parcel not found', 'parcels');
    seller_nav();
    echo '<section class="panel"><p>Parcel not found.</p></section>';
    page_footer();
    exit;
}

page_header('Parcel details', 'parcels');
seller_nav();
?>

<section class="panel form-narrow" style="margin-bottom:22px;">

    <h2><?= e($parcel['tracking_number']) ?></h2>

    <table>
        <tr><th>Recipient name</th><td><?= e($parcel['recipient_name']) ?></td></tr>
        <tr><th>Recipient phone</th><td><?= e($parcel['recipient_phone']) ?></td></tr>
        <tr><th>Delivery address</th><td><?= e($parcel['delivery_address']) ?></td></tr>
        <tr><th>Weight</th><td><?= e((string)$parcel['weight_kg']) ?> kg</td></tr>
        <tr><th>Current status</th><td><?= e($parcel['current_status']) ?></td></tr>
        <tr><th>Registered</th><td><?= e($parcel['created_at']) ?></td></tr>
    </table>

</section>

<section class="panel form-narrow">

    <h2>Status history</h2>

    <div class="table-wrap">
        <table>
            <thead>
                <tr><th>Status</th><th>Date and time</th></tr>
            </thead>
            <tbody>
                <?php if (empty($history)): ?>
                    <tr><td colspan="2" class="empty">No history yet.</td></tr>
                <?php else: ?>
                    <?php foreach ($history as $row): ?>
                        <tr>
                            <td><?= e($row['status']) ?></td>
                            <td><?= e($row['changed_at']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

</section>

<p style="margin-top:20px;"><a href="my_parcels.php">← Back to my parcels</a></p>

<?php page_footer(); ?>