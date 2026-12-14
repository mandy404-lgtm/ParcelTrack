<?php
declare(strict_types=1);

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
/*
 * Module 3 - Admin list of all parcels, filtered by status.
 * Opened from the status cards on the Admin dashboard.
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/delivery.php';

require_role('Admin');

$perPage = 20;

// Status filter: only values from the fixed list are accepted.
$status = is_string($_GET['status'] ?? null) ? $_GET['status'] : '';
if (!in_array($status, PARCEL_STATUSES, true)) {
    $status = '';
}

// Tracking number search: strict format, otherwise ignored.
$tn = is_string($_GET['tn'] ?? null) ? strtoupper(trim($_GET['tn'])) : '';
$tnInvalid = false;
if ($tn !== '' && !preg_match('/^KC[A-Z0-9]{1,12}$/', $tn)) {
    $tnInvalid = true;
    $tn = '';
}

$page = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1;

$parcels = [];
$total = 0;
$totalPages = 1;
$dbError = false;

try {
    $where = 'WHERE 1 = 1';
    $params = [];

    if ($status !== '') {
        $where .= ' AND p.current_status = ?';
        $params[] = $status;
    }
    if ($tn !== '') {
        $where .= ' AND p.tracking_number LIKE ?';
        $params[] = $tn . '%';            // format already restricted to KC + A-Z0-9
    }

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM parcels p $where");
    $stmt->execute($params);
    $total = (int)$stmt->fetchColumn();

    $totalPages = max(1, (int)ceil($total / $perPage));
    $page = min($page, $totalPages);
    $offset = ($page - 1) * $perPage;     // integers computed by the server

    $stmt = $pdo->prepare(
        "SELECT p.parcel_id, p.tracking_number, p.current_status, p.created_at,
                s.full_name AS seller_name,
                r.full_name AS rider_name
         FROM parcels p
         JOIN users s ON s.user_id = p.seller_id
         LEFT JOIN parcel_assignments pa ON pa.parcel_id = p.parcel_id AND pa.ended_at IS NULL
         LEFT JOIN users r ON r.user_id = pa.rider_id
         $where
         ORDER BY p.created_at DESC, p.parcel_id DESC
         LIMIT $perPage OFFSET $offset"
    );
    $stmt->execute($params);
    $parcels = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log('ParcelTrack admin parcel list failed: ' . $e->getMessage());
    $dbError = true;
}

$query = array_filter(['status' => $status, 'tn' => $tn], fn($v) => $v !== '');

page_header('All parcels', 'all_parcels');
?>

<section class="panel">
    <form method="GET" action="parcels.php" class="inline-form" style="margin-bottom:20px;">
        <input class="field field-sm" type="text" name="tn" maxlength="14"
               placeholder="Tracking number" value="<?= e($tn) ?>">
        <select class="field field-sm" name="status">
            <option value="">All statuses</option>
            <?php foreach (PARCEL_STATUSES as $s): ?>
                <option value="<?= e($s) ?>" <?= $status === $s ? 'selected' : '' ?>><?= e($s) ?></option>
            <?php endforeach; ?>
        </select>
        <button class="btn btn-sm" type="submit">Filter</button>
    </form>

    <?php if ($tnInvalid): ?>
        <div class="alert error">Tracking number format is not valid.</div>
    <?php endif; ?>
    <?php if ($dbError): ?>
        <div class="alert error">Unable to load parcels right now. Please try again later.</div>
    <?php endif; ?>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Tracking number</th>
                    <th>Seller</th>
                    <th>Rider</th>
                    <th>Status</th>
                    <th>Registered</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($parcels)): ?>
                <tr><td colspan="6" class="empty">No parcels found.</td></tr>
            <?php else: ?>
                <?php foreach ($parcels as $p): ?>
                    <tr>
                        <td><b><?= e($p['tracking_number']) ?></b></td>
                        <td><?= e($p['seller_name']) ?></td>
                        <td><?= e($p['rider_name'] ?? '—') ?></td>
                        <td><?= status_badge($p['current_status']) ?></td>
                        <td><?= e($p['created_at']) ?></td>
                        <td><a href="parcel_view.php?id=<?= (int)$p['parcel_id'] ?>">View</a></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if (!$dbError && $totalPages > 1): ?>
        <p style="margin-top:20px;">
            <?php if ($page > 1): ?>
                <a href="parcels.php?<?= e(http_build_query($query + ['page' => $page - 1])) ?>">← Previous</a> &nbsp;
            <?php endif; ?>
            Page <?= (int)$page ?> of <?= (int)$totalPages ?>
            <?php if ($page < $totalPages): ?>
                &nbsp; <a href="parcels.php?<?= e(http_build_query($query + ['page' => $page + 1])) ?>">Next →</a>
            <?php endif; ?>
        </p>
    <?php endif; ?>
</section>

<?php page_footer(); ?>
