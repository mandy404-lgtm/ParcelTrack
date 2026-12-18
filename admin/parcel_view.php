<?php
declare(strict_types=1);

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
/*
 * Module 3 - Admin views one parcel: details, status history (who + when),
 * assignment history and the proof-of-delivery photo (SPTS_15).
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/delivery.php';

require_role('Admin');

$parcelId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

$parcel = null;
$history = [];
$assignments = [];
$proof = null;
$dbError = false;

if ($parcelId) {
    try {
        $stmt = $pdo->prepare(
            'SELECT p.parcel_id, p.tracking_number, p.recipient_name, p.recipient_phone,
                    p.delivery_address, p.weight_kg, p.current_status, p.created_at,
                    s.full_name AS seller_name
             FROM parcels p
             JOIN users s ON s.user_id = p.seller_id
             WHERE p.parcel_id = ?
             LIMIT 1'
        );
        $stmt->execute([$parcelId]);
        $parcel = $stmt->fetch();

        if ($parcel) {
            $stmt = $pdo->prepare(
                'SELECT h.status, h.changed_at, u.full_name AS changed_by, u.role
                 FROM parcel_status_history h
                 LEFT JOIN users u ON u.user_id = h.changed_by_user_id
                 WHERE h.parcel_id = ?
                 ORDER BY h.changed_at ASC, h.history_id ASC'
            );
            $stmt->execute([$parcelId]);
            $history = $stmt->fetchAll();

            $stmt = $pdo->prepare(
                'SELECT u.full_name AS rider_name, pa.assigned_at, pa.ended_at
                 FROM parcel_assignments pa
                 JOIN users u ON u.user_id = pa.rider_id
                 WHERE pa.parcel_id = ?
                 ORDER BY pa.assigned_at ASC'
            );
            $stmt->execute([$parcelId]);
            $assignments = $stmt->fetchAll();

            $stmt = $pdo->prepare(
                'SELECT d.uploaded_at, d.file_size, u.full_name AS rider_name
                 FROM delivery_proofs d
                 JOIN users u ON u.user_id = d.rider_id
                 WHERE d.parcel_id = ?
                 LIMIT 1'
            );
            $stmt->execute([$parcelId]);
            $proof = $stmt->fetch() ?: null;
        }
    } catch (PDOException $e) {
        error_log('ParcelTrack admin parcel view failed: ' . $e->getMessage());
        $dbError = true;
    }
}

if (!$parcel) {
    http_response_code($dbError ? 500 : 404);
    page_header('Parcel not found', 'all_parcels');
    echo '<section class="panel"><p>'
        . ($dbError ? 'Unable to load the parcel right now. Please try again later.' : 'Parcel not found.')
        . '</p><p style="margin-top:15px;"><a href="parcels.php">← Back to all parcels</a></p></section>';
    page_footer();
    exit;
}

page_header('Parcel ' . $parcel['tracking_number'], 'all_parcels');
?>

<p style="margin-bottom:20px;"><a href="parcels.php">← Back to all parcels</a></p>

<section class="panel form-narrow" style="margin-bottom:22px;">
    <h2>Parcel details</h2>
    <table>
        <tr><th>Tracking number</th><td><b><?= e($parcel['tracking_number']) ?></b></td></tr>
        <tr><th>Current status</th><td><?= status_badge($parcel['current_status']) ?></td></tr>
        <tr><th>Seller</th><td><?= e($parcel['seller_name']) ?></td></tr>
        <tr><th>Recipient name</th><td><?= e($parcel['recipient_name']) ?></td></tr>
        <tr><th>Recipient phone</th><td><?= e($parcel['recipient_phone']) ?></td></tr>
        <tr><th>Delivery address</th><td><?= e($parcel['delivery_address']) ?></td></tr>
        <tr><th>Weight</th><td><?= e((string)$parcel['weight_kg']) ?> kg</td></tr>
        <tr><th>Registered</th><td><?= e($parcel['created_at']) ?></td></tr>
    </table>
</section>

<section class="panel" style="margin-bottom:22px;">
    <h2>Status history</h2>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Status</th><th>Date and time</th><th>Changed by</th></tr></thead>
            <tbody>
            <?php if (empty($history)): ?>
                <tr><td colspan="3" class="empty">No history yet.</td></tr>
            <?php else: ?>
                <?php foreach ($history as $h): ?>
                    <tr>
                        <td><?= status_badge($h['status']) ?></td>
                        <td><?= e($h['changed_at']) ?></td>
                        <td><?= e(($h['changed_by'] ?? 'Unknown') . ($h['role'] ? ' (' . $h['role'] . ')' : '')) ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="panel" style="margin-bottom:22px;">
    <h2>Rider assignments</h2>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Rider</th><th>Assigned at</th><th>Ended at</th></tr></thead>
            <tbody>
            <?php if (empty($assignments)): ?>
                <tr><td colspan="3" class="empty">Not assigned yet.</td></tr>
            <?php else: ?>
                <?php foreach ($assignments as $a): ?>
                    <tr>
                        <td><?= e($a['rider_name']) ?></td>
                        <td><?= e($a['assigned_at']) ?></td>
                        <td><?= e($a['ended_at'] ?? 'Current') ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="panel form-narrow">
    <h2>Proof of delivery</h2>
    <?php if ($proof): ?>
        <p class="muted" style="margin-bottom:15px;">
            Uploaded by <?= e($proof['rider_name']) ?> on <?= e($proof['uploaded_at']) ?>
            (<?= e(number_format((int)$proof['file_size'] / 1024, 0)) ?> KB)
        </p>
        <img class="proof-img"
             src="view_proof.php?parcel_id=<?= (int)$parcel['parcel_id'] ?>"
             alt="Proof of delivery photo">
    <?php else: ?>
        <p class="muted">No proof-of-delivery photo has been uploaded for this parcel.</p>
    <?php endif; ?>
</section>

<?php page_footer(); ?>
