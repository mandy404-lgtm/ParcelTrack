<?php
declare(strict_types=1);

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
/*
 * Admin dashboard.
 *  - Account statistics and recent users: Module 1 (Member 1).
 *  - Parcel summary by status and recent delivery updates: Module 3 (Member 3), SPTS_16.
 * The counts are read from the database on every page load (no caching).
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/delivery.php';

require_role('Admin');   // server-side check: Sellers/Riders get 403, guests go to login

// Confirm the logged-in administrator still has an active account.
$userId = (int)($_SESSION['user']['user_id'] ?? 0);

if ($userId <= 0) {
    redirect('../login.php');
}

$stmt = $pdo->prepare(
    "SELECT account_status
     FROM users
     WHERE user_id = ?
       AND role = 'Admin'
     LIMIT 1"
);
$stmt->execute([$userId]);
$admin = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$admin || $admin['account_status'] !== 'Active') {
    $_SESSION = [];
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
    redirect('../login.php');
}

$dbError = false;
$counts = ['Seller' => 0, 'Rider' => 0, 'Admin' => 0];
$disabledAccounts = 0;
$totalParcels = 0;
$recentUsers = [];
$statusSummary = array_fill_keys(PARCEL_STATUSES, 0);
$recentUpdates = [];

try {
    // ---------- Module 1: accounts ----------
    foreach (array_keys($counts) as $role) {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM users WHERE role = ?');
        $stmt->execute([$role]);
        $counts[$role] = (int)$stmt->fetchColumn();
    }

    $disabledAccounts = (int)$pdo->query(
        "SELECT COUNT(*) FROM users WHERE account_status = 'Disabled'"
    )->fetchColumn();

    $recentUsers = $pdo->query(
        'SELECT full_name, email, role, account_status, created_at
         FROM users
         ORDER BY created_at DESC
         LIMIT 10'
    )->fetchAll(PDO::FETCH_ASSOC);

    // ---------- Module 3: parcels by status ----------
    $statusSummary = parcel_status_summary($pdo);
    $totalParcels = array_sum($statusSummary);

    $recentUpdates = $pdo->query(
        'SELECT p.parcel_id, p.tracking_number, h.status, h.changed_at,
                u.full_name AS changed_by, u.role
         FROM parcel_status_history h
         JOIN parcels p ON p.parcel_id = h.parcel_id
         LEFT JOIN users u ON u.user_id = h.changed_by_user_id
         ORDER BY h.changed_at DESC, h.history_id DESC
         LIMIT 10'
    )->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('ParcelTrack admin dashboard failed: ' . $e->getMessage());
    $dbError = true;
}

page_header('Admin dashboard', 'dashboard');
?>

<?php if ($dbError): ?>
    <div class="alert error">Some dashboard figures could not be loaded. Please refresh the page.</div>
<?php endif; ?>

<!-- Module 3: parcel summary by status -->
<section class="panel" style="margin-bottom:22px;">
    <h2>Parcels by status <span class="muted" style="font-weight:normal;font-size:13px;">
        (<?= (int)$totalParcels ?> total, updated <?= e(date('d M Y, H:i:s')) ?>)</span></h2>

    <div class="status-grid">
        <?php foreach ($statusSummary as $status => $count): ?>
            <a class="status-card" href="parcels.php?status=<?= e(rawurlencode($status)) ?>">
                <?= status_badge($status) ?>
                <strong><?= (int)$count ?></strong>
            </a>
        <?php endforeach; ?>
    </div>

    <p style="margin-top:18px;">
        <a class="btn btn-sm" href="assign_parcels.php">Assign parcels
            (<?= (int)$statusSummary['Registered'] ?> waiting)</a>
    </p>
</section>

<!-- Module 1: account statistics -->
<div class="stat-grid">
    <div class="stat-card">
        <span>Seller accounts</span>
        <strong><?= (int)$counts['Seller'] ?></strong>
    </div>
    <div class="stat-card">
        <span>Rider accounts</span>
        <strong><?= (int)$counts['Rider'] ?></strong>
    </div>
    <div class="stat-card">
        <span>Disabled accounts</span>
        <strong><?= (int)$disabledAccounts ?></strong>
    </div>
</div>

<!-- Module 3: latest status changes (who and when) -->
<section class="panel" style="margin-bottom:22px;">
    <h2>Latest delivery updates</h2>
    <div class="table-wrap">
        <table>
            <thead>
                <tr><th>Tracking number</th><th>Status</th><th>Changed by</th><th>Date and time</th></tr>
            </thead>
            <tbody>
            <?php if (empty($recentUpdates)): ?>
                <tr><td colspan="4" class="empty">No status updates yet.</td></tr>
            <?php else: ?>
                <?php foreach ($recentUpdates as $u): ?>
                    <tr>
                        <td><a href="parcel_view.php?id=<?= (int)$u['parcel_id'] ?>"><b><?= e($u['tracking_number']) ?></b></a></td>
                        <td><?= status_badge($u['status']) ?></td>
                        <td><?= e(($u['changed_by'] ?? 'Unknown') . ($u['role'] ? ' (' . $u['role'] . ')' : '')) ?></td>
                        <td><?= e($u['changed_at']) ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<!-- Module 1: recently registered users -->
<section class="panel">
    <h2>Recently registered users</h2>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Full name</th>
                    <th>Email</th>
                    <th>Role</th>
                    <th>Account status</th>
                    <th>Created date</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($recentUsers)): ?>
                <tr><td colspan="5" class="empty">No user accounts found.</td></tr>
            <?php else: ?>
                <?php foreach ($recentUsers as $user): ?>
                    <tr>
                        <td><b><?= e($user['full_name']) ?></b></td>
                        <td><?= e($user['email']) ?></td>
                        <td><?= e($user['role']) ?></td>
                        <td><?= e($user['account_status']) ?></td>
                        <td><?= e($user['created_at']) ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<?php page_footer(); ?>
