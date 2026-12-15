<?php
declare(strict_types=1);

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
/*
 * Module 3 - Admin assigns (or reassigns) parcels to Riders.
 * SPTS_12: list unassigned parcels, choose an active Rider, status -> Assigned,
 *          reassign allowed only before the parcel is Out for Delivery.
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/delivery.php';

require_role('Admin');                       // server-side role check (403 for others)

$adminId = (int)$_SESSION['user']['user_id'];
$errors  = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $parcelId = filter_input(INPUT_POST, 'parcel_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $riderId  = filter_input(INPUT_POST, 'rider_id',  FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

    if (!$parcelId || !$riderId) {
        $errors[] = 'Please choose a valid parcel and an active rider.';
    } else {
        try {
            $pdo->beginTransaction();

            // Lock the parcel row so two Admins cannot assign it at the same time.
            $stmt = $pdo->prepare(
                'SELECT parcel_id, tracking_number, current_status
                 FROM parcels
                 WHERE parcel_id = ?
                 FOR UPDATE'
            );
            $stmt->execute([$parcelId]);
            $parcel = $stmt->fetch();

            // The chosen account must be an ACTIVE Rider (disabled riders cannot receive parcels).
            $stmt = $pdo->prepare(
                "SELECT user_id
                 FROM users
                 WHERE user_id = ? AND role = 'Rider' AND account_status = 'Active'
                 LIMIT 1"
            );
            $stmt->execute([$riderId]);
            $rider = $stmt->fetch();

            if (!$parcel) {
                $pdo->rollBack();
                $errors[] = 'Parcel not found.';
            } elseif (!in_array($parcel['current_status'], ASSIGNABLE_STATUSES, true)) {
                $pdo->rollBack();
                $errors[] = 'This parcel can no longer be assigned because it is already out for delivery or completed.';
            } elseif (!$rider) {
                $pdo->rollBack();
                $errors[] = 'Please choose an active rider.';
            } else {
                $stmt = $pdo->prepare(
                    'SELECT rider_id
                     FROM parcel_assignments
                     WHERE parcel_id = ? AND ended_at IS NULL
                     FOR UPDATE'
                );
                $stmt->execute([$parcelId]);
                $current = $stmt->fetch();

                if ($current && (int)$current['rider_id'] === $riderId) {
                    $pdo->rollBack();
                    $errors[] = 'This parcel is already assigned to that rider.';
                } else {
                    // Close any previous assignment (reassignment keeps the history).
                    $pdo->prepare(
                        'UPDATE parcel_assignments
                         SET ended_at = NOW()
                         WHERE parcel_id = ? AND ended_at IS NULL'
                    )->execute([$parcelId]);

                    $adminColumn = assignment_admin_column($pdo);
                    if ($adminColumn !== null) {
                        // Column name comes only from a fixed whitelist in delivery.php.
                        $pdo->prepare(
                            "INSERT INTO parcel_assignments (parcel_id, rider_id, `$adminColumn`, assigned_at)
                             VALUES (?, ?, ?, NOW())"
                        )->execute([$parcelId, $riderId, $adminId]);
                    } else {
                        $pdo->prepare(
                            'INSERT INTO parcel_assignments (parcel_id, rider_id, assigned_at)
                             VALUES (?, ?, NOW())'
                        )->execute([$parcelId, $riderId]);
                    }

                    record_status_change($pdo, $parcelId, 'Assigned', $adminId);

                    $pdo->commit();

                    $description = $current
                        ? 'Parcel reassigned from rider #' . (int)$current['rider_id'] . ' to rider #' . $riderId
                        : 'Parcel assigned to rider #' . $riderId;

                    audit_log($pdo, $adminId, 'PARCEL_ASSIGNED', 'parcel', $parcelId, $description);

                    flash('success', 'Parcel ' . $parcel['tracking_number'] . ' has been assigned.');
                    redirect('assign_parcels.php');
                }
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('ParcelTrack assign parcel failed: ' . $e->getMessage());
            $errors[] = 'Unable to assign the parcel right now. Please try again.';
        }
    }
}

/* ---------- Data for the page ---------- */

$riders = [];
$unassigned = [];
$assigned = [];
$loadError = false;

try {
    $riders = $pdo->query(
        "SELECT user_id, full_name
         FROM users
         WHERE role = 'Rider' AND account_status = 'Active'
         ORDER BY full_name"
    )->fetchAll();

    $unassigned = $pdo->query(
        "SELECT parcel_id, tracking_number, delivery_address, weight_kg, created_at
         FROM parcels
         WHERE current_status = 'Registered'
         ORDER BY created_at ASC
         LIMIT 100"
    )->fetchAll();

    $assigned = $pdo->query(
        "SELECT p.parcel_id, p.tracking_number, p.delivery_address,
                u.user_id AS rider_id, u.full_name AS rider_name,
                u.account_status AS rider_status, pa.assigned_at
         FROM parcels p
         JOIN parcel_assignments pa ON pa.parcel_id = p.parcel_id AND pa.ended_at IS NULL
         JOIN users u ON u.user_id = pa.rider_id
         WHERE p.current_status = 'Assigned'
         ORDER BY pa.assigned_at DESC
         LIMIT 100"
    )->fetchAll();
} catch (PDOException $e) {
    error_log('ParcelTrack assign page load failed: ' . $e->getMessage());
    $loadError = true;
}

/**
 * Rider drop-down. Values are integer IDs; names are HTML-encoded.
 */
function rider_select(array $riders, int $exclude = 0): string
{
    $html = '<select class="field field-sm" name="rider_id" required>';
    $html .= '<option value="">Choose rider</option>';
    foreach ($riders as $r) {
        if ((int)$r['user_id'] === $exclude) {
            continue;
        }
        $html .= '<option value="' . (int)$r['user_id'] . '">' . e($r['full_name']) . '</option>';
    }
    return $html . '</select>';
}

page_header('Assign parcels', 'assign');
?>

<?php foreach ($errors as $error): ?>
    <div class="alert error"><?= e($error) ?></div>
<?php endforeach; ?>

<?php if ($loadError): ?>
    <div class="alert error">Unable to load parcels right now. Please try again later.</div>
<?php elseif (empty($riders)): ?>
    <div class="alert warning">There are no active riders. Create a rider account first.</div>
<?php endif; ?>

<section class="panel" style="margin-bottom:22px;">
    <h2>Unassigned parcels (<?= count($unassigned) ?>)</h2>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Tracking number</th>
                    <th>Delivery address</th>
                    <th>Weight</th>
                    <th>Registered</th>
                    <th>Assign to rider</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($unassigned)): ?>
                <tr><td colspan="5" class="empty">No parcels are waiting for a rider.</td></tr>
            <?php else: ?>
                <?php foreach ($unassigned as $p): ?>
                    <tr>
                        <td><a href="parcel_view.php?id=<?= (int)$p['parcel_id'] ?>"><b><?= e($p['tracking_number']) ?></b></a></td>
                        <td><?= e($p['delivery_address']) ?></td>
                        <td><?= e((string)$p['weight_kg']) ?> kg</td>
                        <td><?= e($p['created_at']) ?></td>
                        <td>
                            <form method="POST" class="inline-form">
                                <?= csrf_field() ?>
                                <input type="hidden" name="parcel_id" value="<?= (int)$p['parcel_id'] ?>">
                                <?= rider_select($riders) ?>
                                <button class="btn btn-sm" type="submit">Assign</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="panel">
    <h2>Assigned, not yet out for delivery (<?= count($assigned) ?>)</h2>
    <p class="muted" style="margin-bottom:15px;">
        A parcel can be reassigned until the rider marks it Out for Delivery.
    </p>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Tracking number</th>
                    <th>Current rider</th>
                    <th>Assigned at</th>
                    <th>Reassign</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($assigned)): ?>
                <tr><td colspan="4" class="empty">No parcels in this state.</td></tr>
            <?php else: ?>
                <?php foreach ($assigned as $p): ?>
                    <tr>
                        <td><a href="parcel_view.php?id=<?= (int)$p['parcel_id'] ?>"><b><?= e($p['tracking_number']) ?></b></a></td>
                        <td>
                            <?= e($p['rider_name']) ?>
                            <?php if ($p['rider_status'] !== 'Active'): ?>
                                <span class="badge badge-failed">Rider disabled</span>
                            <?php endif; ?>
                        </td>
                        <td><?= e($p['assigned_at']) ?></td>
                        <td>
                            <form method="POST" class="inline-form">
                                <?= csrf_field() ?>
                                <input type="hidden" name="parcel_id" value="<?= (int)$p['parcel_id'] ?>">
                                <?= rider_select($riders, (int)$p['rider_id']) ?>
                                <button class="btn btn-sm" type="submit">Reassign</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<?php page_footer(); ?>
