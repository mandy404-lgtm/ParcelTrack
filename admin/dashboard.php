<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

require_role('Admin');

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

$counts = [];

// Count accounts by role.
foreach (['Seller', 'Rider', 'Admin'] as $role) {

    $stmt = $pdo->prepare(
        'SELECT COUNT(*)
         FROM users
         WHERE role = ?'
    );

    $stmt->execute([$role]);

    $counts[$role] = (int)$stmt->fetchColumn();
}

// Count disabled accounts.
$disabledAccounts = (int)$pdo->query(
    "SELECT COUNT(*)
     FROM users
     WHERE account_status = 'Disabled'"
)->fetchColumn();

// Count all parcels.
$totalParcels = (int)$pdo->query(
    'SELECT COUNT(*) FROM parcels'
)->fetchColumn();

// Retrieve the latest registered users.
$recentUsers = $pdo->query(
    'SELECT
        full_name,
        email,
        role,
        account_status,
        created_at
     FROM users
     ORDER BY created_at DESC
     LIMIT 10'
)->fetchAll(PDO::FETCH_ASSOC);

page_header('Admin dashboard', 'dashboard');
?>

<div class="stat-grid">

    <div class="stat-card">
        <span>Seller accounts</span>
        <strong><?= e((string)$counts['Seller']) ?></strong>
    </div>

    <div class="stat-card">
        <span>Rider accounts</span>
        <strong><?= e((string)$counts['Rider']) ?></strong>
    </div>

    <div class="stat-card">
        <span>Total parcels</span>
        <strong><?= e((string)$totalParcels) ?></strong>
    </div>

    <div class="stat-card">
        <span>Disabled accounts</span>
        <strong><?= e((string)$disabledAccounts) ?></strong>
    </div>

</div>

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

                    <tr>
                        <td colspan="5" class="empty">
                            No user accounts found.
                        </td>
                    </tr>

                <?php else: ?>

                    <?php foreach ($recentUsers as $user): ?>

                        <tr>

                            <td>
                                <b><?= e($user['full_name']) ?></b>
                            </td>

                            <td>
                                <?= e($user['email']) ?>
                            </td>

                            <td>
                                <?= e($user['role']) ?>
                            </td>

                            <td>
                                <?= e($user['account_status']) ?>
                            </td>

                            <td>
                                <?= e($user['created_at']) ?>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php endif; ?>

            </tbody>

        </table>

    </div>

</section>

<?php page_footer(); ?>