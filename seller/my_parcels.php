<?php

declare(strict_types=1);

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/tracking.php';

require_role('Seller');

$sellerId = (int)$_SESSION['user']['user_id'];
$perPage = 10;

$allowedStatuses = ['Registered', 'Assigned', 'Out for Delivery', 'Delivered', 'Failed'];

// Read and sanitise GET inputs
$q = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$q = preg_replace('/[\x00-\x1F\x7F]/', '', $q) ?? '';
$q = mb_substr($q, 0, 100, 'UTF-8');

$status = is_string($_GET['status'] ?? null) ? $_GET['status'] : '';
if (!in_array($status, $allowedStatuses, true)) {
    $status = '';
}

$page = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT);
$page = ($page && $page > 0) ? $page : 1;

$parcels = [];
$total = 0;
$dbError = false;

try {
    // Always restrict to the logged-in seller
    $where = 'WHERE seller_id = ?';
    $params = [$sellerId];

    if ($q !== '') {
        $where .= ' AND (tracking_number LIKE ? OR recipient_name LIKE ?)';
        // Escape LIKE wildcards in user input
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $params[] = $like;
        $params[] = $like;
    }

    if ($status !== '') {
        $where .= ' AND current_status = ?';
        $params[] = $status;
    }

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM parcels $where");
    $stmt->execute($params);
    $total = (int)$stmt->fetchColumn();

    $totalPages = max(1, (int)ceil($total / $perPage));
    if ($page > $totalPages) {
        $page = $totalPages;
    }
    $offset = ($page - 1) * $perPage;

    // LIMIT/OFFSET are integers we computed ourselves
    $stmt = $pdo->prepare(
        "SELECT parcel_id, tracking_number, recipient_name, current_status, created_at
         FROM parcels
         $where
         ORDER BY created_at DESC, parcel_id DESC
         LIMIT $perPage OFFSET $offset"
    );
    $stmt->execute($params);
    $parcels = $stmt->fetchAll();

} catch (PDOException $e) {
    error_log('ParcelTrack my_parcels failed: ' . $e->getMessage());
    $dbError = true;
    $totalPages = 1;
}

$qs = http_build_query(array_filter(['q' => $q, 'status' => $status], fn($v) => $v !== ''));
$base = 'my_parcels.php' . ($qs !== '' ? '?' . $qs . '&' : '?');

page_header('My parcels', 'parcels');
seller_nav();
?>

<section class="panel">

    <h2>Search my parcels</h2>

    <form method="GET" action="my_parcels.php" style="display:flex;gap:12px;flex-wrap:wrap;margin-bottom:20px;">

        <label for="parcel_search" style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;">Search tracking number or recipient name</label>
        <input class="field" id="parcel_search" style="flex:2;min-width:200px;" type="text" name="q"
               maxlength="100" placeholder="Tracking number or recipient name"
               value="<?= e($q) ?>">

        <label for="parcel_status" style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;">Filter by status</label>
        <select class="field" id="parcel_status" style="flex:1;min-width:150px;" name="status">
            <option value="">All statuses</option>
            <?php foreach ($allowedStatuses as $s): ?>
                <option value="<?= e($s) ?>" <?= $status === $s ? 'selected' : '' ?>>
                    <?= e($s) ?>
                </option>
            <?php endforeach; ?>
        </select>

        <button class="btn" type="submit">Search</button>
    </form>

    <?php if ($dbError): ?>
        <div class="alert error">Unable to load parcels right now. Please try again.</div>
    <?php endif; ?>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Tracking number</th>
                    <th>Recipient</th>
                    <th>Status</th>
                    <th>Registered date</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($parcels)): ?>
                    <tr><td colspan="5" class="empty">No parcels found.</td></tr>
                <?php else: ?>
                    <?php foreach ($parcels as $p): ?>
                        <tr>
                            <td><b><?= e($p['tracking_number']) ?></b></td>
                            <td><?= e($p['recipient_name']) ?></td>
                            <td><?= e($p['current_status']) ?></td>
                            <td><?= e($p['created_at']) ?></td>
                            <td><a href="parcel_detail.php?id=<?= (int)$p['parcel_id'] ?>">View</a></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if (!$dbError && $totalPages > 1): ?>
        <p style="margin-top:20px;">
            <?php if ($page > 1): ?>
                <a href="<?= e($base) ?>page=<?= $page - 1 ?>">← Previous</a> &nbsp;
            <?php endif; ?>
            Page <?= (int)$page ?> of <?= (int)$totalPages ?>
            <?php if ($page < $totalPages): ?>
                &nbsp; <a href="<?= e($base) ?>page=<?= $page + 1 ?>">Next →</a>
            <?php endif; ?>
        </p>
    <?php endif; ?>

</section>

<?php page_footer(); ?>