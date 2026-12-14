<?php
declare(strict_types=1);

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

require_role('Rider');

$userId = (int)$_SESSION['user']['user_id'];

$stmt = $pdo->prepare(
    'SELECT COUNT(*)
     FROM parcel_assignments
     WHERE rider_id = ? AND ended_at IS NULL'
);
$stmt->execute([$userId]);
$activeAssignments = (int)$stmt->fetchColumn();

$stmt = $pdo->prepare(
    'SELECT
        p.tracking_number,
        p.recipient_name,
        p.recipient_phone,
        p.delivery_address,
        p.current_status,
        pa.assigned_at
     FROM parcel_assignments pa
     JOIN parcels p ON p.parcel_id = pa.parcel_id
     WHERE pa.rider_id = ?
       AND pa.ended_at IS NULL
     ORDER BY pa.assigned_at DESC'
);
$stmt->execute([$userId]);
$assignments = $stmt->fetchAll();

page_header('Rider dashboard', 'dashboard');
?>

<div class="stat-grid">

    <div class="stat-card">
        <span>Active assignments</span>
        <strong><?= $activeAssignments ?></strong>
    </div>

    <div class="stat-card">
        <span>Account role</span>
        <strong>Rider</strong>
    </div>

    <div class="stat-card">
        <span>Account status</span>
        <strong>Active</strong>
    </div>

</div>

<section class="panel">

    <h2>My assigned parcels</h2>

    <div class="table-wrap">

        <table>

            <thead>
                <tr>
                    <th>Tracking number</th>
                    <th>Recipient</th>
                    <th>Phone</th>
                    <th>Delivery address</th>
                    <th>Status</th>
                    <th>Assigned date</th>
                </tr>
            </thead>

            <tbody>

                <?php if (empty($assignments)): ?>

                    <tr>
                        <td colspan="6" class="empty">
                            There are no active parcel assignments.
                        </td>
                    </tr>

                <?php else: ?>

                    <?php foreach ($assignments as $parcel): ?>

                        <tr>
                            <td>
                                <b><?= e($parcel['tracking_number']) ?></b>
                            </td>

                            <td><?= e($parcel['recipient_name']) ?></td>

                            <td><?= e($parcel['recipient_phone']) ?></td>

                            <td><?= e($parcel['delivery_address']) ?></td>

                            <td><?= e($parcel['current_status']) ?></td>

                            <td><?= e($parcel['assigned_at']) ?></td>
                        </tr>

                    <?php endforeach; ?>

                <?php endif; ?>

            </tbody>

        </table>

    </div>

</section>

<?php page_footer(); ?>
