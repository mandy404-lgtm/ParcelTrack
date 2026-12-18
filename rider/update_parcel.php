<?php
declare(strict_types=1);

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
/*
 * Module 3 - Rider updates delivery status and uploads proof of delivery.
 *   SPTS_14: Out for Delivery / Delivered / Failed, allowed flow only,
 *            new status + date/time + user saved in the status history.
 *   SPTS_15: one JPG/PNG proof photo, checked, renamed randomly, stored
 *            outside the web root, success pop-up / error message.
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/delivery.php';

require_role('Rider');

$riderId = (int)$_SESSION['user']['user_id'];
$errors = [];

/**
 * Load a parcel ONLY if it is currently assigned to this Rider.
 * This query is the server-side ownership check (no IDOR).
 */
function load_assigned_parcel(PDO $pdo, int $parcelId, int $riderId, bool $lock = false): ?array
{
    $sql = 'SELECT p.parcel_id, p.tracking_number, p.recipient_name, p.recipient_phone,
                   p.delivery_address, p.weight_kg, p.current_status
            FROM parcels p
            JOIN parcel_assignments pa
              ON pa.parcel_id = p.parcel_id
             AND pa.ended_at IS NULL
            WHERE p.parcel_id = ?
              AND pa.rider_id = ?
            LIMIT 1' . ($lock ? ' FOR UPDATE' : '');

    $stmt = $pdo->prepare($sql);
    $stmt->execute([$parcelId, $riderId]);
    $row = $stmt->fetch();

    return $row ?: null;
}

function show_not_found(int $code = 404, string $message = 'Parcel not found.'): never
{
    http_response_code($code);
    page_header('Parcel not found', 'deliveries');
    echo '<section class="panel"><p>' . e($message) . '</p>'
        . '<p style="margin-top:15px;"><a href="my_deliveries.php">← Back to my deliveries</a></p></section>';
    page_footer();
    exit;
}

/* ---------- 1. Validate the parcel ID (blocks "1 OR 1=1", "abc", negatives) ---------- */

$parcelId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$parcelId) {
    show_not_found();
}

/* ---------- 2. Ownership check: parcel must be assigned to this Rider ---------- */

try {
    $parcel = load_assigned_parcel($pdo, $parcelId, $riderId);
} catch (PDOException $e) {
    error_log('ParcelTrack rider parcel load failed: ' . $e->getMessage());
    show_not_found(500, 'Unable to load this parcel right now. Please try again later.');
}

if (!$parcel) {
    audit_log($pdo, $riderId, 'PARCEL_ACCESS_DENIED', 'parcel', $parcelId,
        'Rider requested a parcel that is not assigned to them or does not exist');
    show_not_found();
}

/* ---------- 3. Handle the update ---------- */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // If the request is bigger than post_max_size, PHP drops $_POST and $_FILES.
    // Show a clear message instead of a confusing CSRF error.
    if (empty($_POST) && empty($_FILES) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        $errors[] = 'The photo is too large. The maximum size is 5 MB.';
        audit_log($pdo, $riderId, 'UPLOAD_REJECTED', 'parcel', $parcelId,
            'Proof upload rejected: request larger than server limit');
    } else {
        verify_csrf();

        $newStatus = is_string($_POST['status'] ?? null) ? $_POST['status'] : '';

        if (!in_array($newStatus, PARCEL_STATUSES, true)) {
            $errors[] = 'Please choose a valid status.';
        } elseif (!rider_can_change_status($parcel['current_status'], $newStatus)) {
            $errors[] = 'This status change is not allowed. A parcel must go Assigned → Out for Delivery → Delivered or Failed.';
        } else {
            $upload = null;

            if (in_array($newStatus, PROOF_REQUIRED_STATUSES, true)) {
                [$uploadError, $upload] = validate_proof_upload($_FILES['proof_photo'] ?? null);

                if ($uploadError !== null) {
                    $errors[] = $uploadError;
                    audit_log($pdo, $riderId, 'UPLOAD_REJECTED', 'parcel', $parcelId,
                        'Proof upload rejected: ' . $uploadError);
                }
            }

            if (empty($errors)) {
                $storedName = null;
                $storedPath = null;

                try {
                    // Save the photo first (random name, outside the web root) ...
                    if ($upload !== null) {
                        $storedName = store_proof_photo($upload);
                        $storedPath = proof_file_path($storedName);
                    }

                    // ... then update the database in one transaction.
                    $pdo->beginTransaction();

                    $locked = load_assigned_parcel($pdo, $parcelId, $riderId, true);
                    if (!$locked) {
                        throw new DomainException('Parcel is no longer assigned to this rider.');
                    }
                    if (!rider_can_change_status($locked['current_status'], $newStatus)) {
                        throw new DomainException('Parcel status changed before this update.');
                    }

                    record_status_change($pdo, $parcelId, $newStatus, $riderId);

                    if ($storedName !== null) {
                        $pdo->prepare(
                            'INSERT INTO delivery_proofs
                                (parcel_id, rider_id, stored_name, mime_type, file_size, sha256)
                             VALUES (?, ?, ?, ?, ?, ?)'
                        )->execute([
                            $parcelId,
                            $riderId,
                            $storedName,
                            $upload['mime'],
                            (int)filesize($storedPath),
                            hash_file('sha256', $storedPath),
                        ]);
                    }

                    $pdo->commit();

                    audit_log($pdo, $riderId, 'PARCEL_STATUS_CHANGED', 'parcel', $parcelId,
                        'Status changed from ' . $locked['current_status'] . ' to ' . $newStatus);

                    if ($storedName !== null) {
                        audit_log($pdo, $riderId, 'PROOF_UPLOADED', 'parcel', $parcelId,
                            'Proof-of-delivery photo saved (' . $upload['mime'] . ')');
                    }

                    $_SESSION['m3_popup'] = [
                        'status' => $newStatus,
                        'photo'  => $storedName !== null,
                    ];
                    redirect('update_parcel.php?id=' . $parcelId);

                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    // Never keep a photo that is not linked to a saved update.
                    if ($storedPath !== null && is_file($storedPath)) {
                        @unlink($storedPath);
                    }

                    if ($e instanceof DomainException) {
                        $errors[] = 'This parcel was changed by someone else. Please reload the page and try again.';
                    } else {
                        error_log('ParcelTrack status update failed: ' . $e->getMessage());
                        $errors[] = 'Unable to save the update. Nothing was changed. Please try again.';
                    }
                }
            }
        }
    }
}

/* ---------- 4. Page data ---------- */

$history = [];
try {
    $stmt = $pdo->prepare(
        'SELECT status, changed_at
         FROM parcel_status_history
         WHERE parcel_id = ?
         ORDER BY changed_at ASC, history_id ASC'
    );
    $stmt->execute([$parcelId]);
    $history = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log('ParcelTrack rider history load failed: ' . $e->getMessage());
}

$options = RIDER_TRANSITIONS[$parcel['current_status']] ?? [];
$isOpen = in_array($parcel['current_status'], ['Assigned', 'Out for Delivery'], true);

$popup = $_SESSION['m3_popup'] ?? null;
unset($_SESSION['m3_popup']);

page_header('Update parcel ' . $parcel['tracking_number'], 'deliveries');
?>

<p style="margin-bottom:20px;"><a href="my_deliveries.php">← Back to my deliveries</a></p>

<?php if (is_array($popup)): ?>
    <!-- Success pop-up (SPTS_15). Closes without JavaScript. -->
    <dialog class="popup" open>
        <div class="popup-icon">✓</div>
        <h2><?= !empty($popup['photo']) ? 'Photo saved successfully' : 'Status updated' ?></h2>
        <p class="muted">
            Parcel <?= e($parcel['tracking_number']) ?> is now
            <b><?= e((string)($popup['status'] ?? '')) ?></b>.
            <?php if (!empty($popup['photo'])): ?>
                The proof-of-delivery photo has been saved.
            <?php endif; ?>
        </p>
        <form method="dialog"><button class="btn" type="submit">OK</button></form>
    </dialog>
<?php endif; ?>

<?php foreach ($errors as $error): ?>
    <div class="alert error"><?= e($error) ?></div>
<?php endforeach; ?>

<section class="panel form-narrow" style="margin-bottom:22px;">
    <h2>Delivery details</h2>
    <table>
        <tr><th>Tracking number</th><td><b><?= e($parcel['tracking_number']) ?></b></td></tr>
        <tr><th>Current status</th><td><?= status_badge($parcel['current_status']) ?></td></tr>
        <?php if ($isOpen): ?>
            <tr><th>Recipient</th><td><?= e($parcel['recipient_name']) ?></td></tr>
            <tr><th>Phone</th><td><?= e($parcel['recipient_phone']) ?></td></tr>
            <tr><th>Address</th><td><?= e($parcel['delivery_address']) ?></td></tr>
        <?php endif; ?>
        <tr><th>Weight</th><td><?= e((string)$parcel['weight_kg']) ?> kg</td></tr>
    </table>
</section>

<?php if (!empty($options)): ?>
<section class="panel form-narrow" style="margin-bottom:22px;">
    <h2>Update status</h2>

    <form method="POST" action="update_parcel.php?id=<?= (int)$parcelId ?>" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <input type="hidden" name="MAX_FILE_SIZE" value="<?= PROOF_MAX_BYTES ?>">

        <div class="form-group">
            <label for="status">New status</label>
            <select class="field" id="status" name="status" required>
                <option value="">Choose status</option>
                <?php foreach ($options as $option): ?>
                    <option value="<?= e($option) ?>"><?= e($option) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <?php if (array_intersect($options, PROOF_REQUIRED_STATUSES)): ?>
            <div class="form-group">
                <label for="proof_photo">Proof-of-delivery photo</label>
                <input class="field field-file" type="file" id="proof_photo" name="proof_photo"
                       accept=".jpg,.jpeg,.png,image/jpeg,image/png" required>
                <div class="help-text">One JPG or PNG photo, maximum 5 MB. Required for Delivered and Failed.</div>
            </div>
        <?php endif; ?>

        <button class="btn" type="submit">Save update</button>
    </form>
</section>
<?php else: ?>
    <div class="alert info">This delivery is complete. No further updates are allowed.</div>
<?php endif; ?>

<section class="panel form-narrow">
    <h2>Status history</h2>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Status</th><th>Date and time</th></tr></thead>
            <tbody>
            <?php if (empty($history)): ?>
                <tr><td colspan="2" class="empty">No history yet.</td></tr>
            <?php else: ?>
                <?php foreach ($history as $h): ?>
                    <tr>
                        <td><?= status_badge($h['status']) ?></td>
                        <td><?= e($h['changed_at']) ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<?php page_footer(); ?>
