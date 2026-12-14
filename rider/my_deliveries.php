<?php
declare(strict_types=1);

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
/*
 * Module 3 - Rider views ONLY the parcels currently assigned to them (SPTS_13).
 * Recipient phone and address are shown only while the parcel is still being
 * delivered (need-to-know, Policy P3). Completed parcels show status only.
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/delivery.php';

require_role('Rider');

$riderId = (int)$_SESSION['user']['user_id'];

$active = [];
$completed = [];
$dbError = false;

try {
    // The rider_id condition is what limits the list to this Rider's parcels.
    $stmt = $pdo->prepare(
        "SELECT p.parcel_id, p.tracking_number, p.recipient_name, p.recipient_phone,
                p.delivery_address, p.weight_kg, p.current_status, pa.assigned_at
         FROM parcel_assignments pa
         JOIN parcels p ON p.parcel_id = pa.parcel_id
         WHERE pa.rider_id = ?
           AND pa.ended_at IS NULL
           AND p.current_status IN ('Assigned', 'Out for Delivery')
         ORDER BY FIELD(p.current_status, 'Out for Delivery', 'Assigned'), pa.assigned_at ASC"
    );
    $stmt->execute([$riderId]);
    $active = $stmt->fetchAll();

    $stmt = $pdo->prepare(
        "SELECT p.parcel_id, p.tracking_number, p.current_status,
                (SELECT MAX(h.changed_at) FROM parcel_status_history h
                  WHERE h.parcel_id = p.parcel_id) AS last_update
         FROM parcel_assignments pa
         JOIN parcels p ON p.parcel_id = pa.parcel_id
         WHERE pa.rider_id = ?
           AND pa.ended_at IS NULL
           AND p.current_status IN ('Delivered', 'Failed')
         ORDER BY last_update DESC
         LIMIT 20"
    );
    $stmt->execute([$riderId]);
    $completed = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log('ParcelTrack rider deliveries failed: ' . $e->getMessage());
    $dbError = true;
}

page_header('My deliveries', 'deliveries');
?>

<?php if ($dbError): ?>
    <div class="alert error">Unable to load your deliveries right now. Please try again later.</div>
<?php endif; ?>

<section class="panel" style="margin-bottom:22px;">
    <h2>To deliver (<?= count($active) ?>)</h2>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Tracking number</th>
                    <th>Recipient</th>
                    <th>Phone</th>
                    <th>Delivery address</th>
                    <th>Weight</th>
                    <th>Status</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($active)): ?>
                <tr><td colspan="7" class="empty">You have no parcels to deliver.</td></tr>
            <?php else: ?>
                <?php foreach ($active as $p): ?>
                    <tr>
                        <td><b><?= e($p['tracking_number']) ?></b></td>
                        <td><?= e($p['recipient_name']) ?></td>
                        <td><?= e($p['recipient_phone']) ?></td>
                        <td><?= e($p['delivery_address']) ?></td>
                        <td><?= e((string)$p['weight_kg']) ?> kg</td>
                        <td><?= status_badge($p['current_status']) ?></td>
                        <td><a class="btn btn-sm" href="update_parcel.php?id=<?= (int)$p['parcel_id'] ?>">Update</a></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="panel">
    <h2>Completed (latest 20)</h2>
    <div class="table-wrap">
        <table>
            <thead>
                <tr><th>Tracking number</th><th>Outcome</th><th>Last update</th></tr>
            </thead>
            <tbody>
            <?php if (empty($completed)): ?>
                <tr><td colspan="3" class="empty">No completed deliveries yet.</td></tr>
            <?php else: ?>
                <?php foreach ($completed as $p): ?>
                    <tr>
                        <td><b><?= e($p['tracking_number']) ?></b></td>
                        <td><?= status_badge($p['current_status']) ?></td>
                        <td><?= e($p['last_update']) ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<?php page_footer(); ?>
