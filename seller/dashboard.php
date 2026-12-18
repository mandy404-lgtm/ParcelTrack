<?php
declare(strict_types=1);

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

require_role('Seller');

$userId = (int)$_SESSION['user']['user_id'];

$stmt = $pdo->prepare(
    'SELECT COUNT(*) FROM parcels WHERE seller_id = ?'
);
$stmt->execute([$userId]);
$totalParcels = (int)$stmt->fetchColumn();

$stmt = $pdo->prepare(
    "SELECT COUNT(*) FROM parcels
     WHERE seller_id = ? AND current_status = 'Delivered'"
);
$stmt->execute([$userId]);
$delivered = (int)$stmt->fetchColumn();

$stmt = $pdo->prepare(
    "SELECT COUNT(*) FROM parcels
     WHERE seller_id = ? AND current_status <> 'Delivered'"
);
$stmt->execute([$userId]);
$inProgress = (int)$stmt->fetchColumn();

$stmt = $pdo->prepare(
    'SELECT tracking_number, recipient_name, current_status, created_at
     FROM parcels
     WHERE seller_id = ?
     ORDER BY created_at DESC
     LIMIT 10'
);
$stmt->execute([$userId]);
$parcels = $stmt->fetchAll();

page_header('Seller dashboard', 'dashboard');
?>

<div class="stat-grid">

    <div class="stat-card">
        <span>Total parcels</span>
        <strong><?= $totalParcels ?></strong>
    </div>

    <div class="stat-card">
        <span>Delivered parcels</span>
        <strong><?= $delivered ?></strong>
    </div>

    <div class="stat-card">
        <span>Other parcel statuses</span>
        <strong><?= $inProgress ?></strong>
    </div>

</div>

<section class="panel">

    <h2>Your recent parcels</h2>

    <div class="table-wrap">

        <table>

            <thead>
                <tr>
                    <th>Tracking number</th>
                    <th>Recipient</th>
                    <th>Status</th>
                    <th>Registered date</th>
                </tr>
            </thead>

            <tbody>

                <?php if (empty($parcels)): ?>

                    <tr>
                        <td colspan="4" class="empty">
                            You have not registered any parcels yet.
                        </td>
                    </tr>

                <?php else: ?>

                    <?php foreach ($parcels as $parcel): ?>

                        <tr>
                            <td>
                                <b><?= e($parcel['tracking_number']) ?></b>
                            </td>

                            <td><?= e($parcel['recipient_name']) ?></td>

                            <td><?= e($parcel['current_status']) ?></td>

                            <td><?= e($parcel['created_at']) ?></td>
                        </tr>

                    <?php endforeach; ?>

                <?php endif; ?>

            </tbody>

        </table>

    </div>

</section>

<?php page_footer(); ?>