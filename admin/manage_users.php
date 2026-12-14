<?php
declare(strict_types=1);

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

require_role('Admin');

$adminId = (int)$_SESSION['user']['user_id'];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf();

    $riderId = filter_input(
        INPUT_POST,
        'rider_id',
        FILTER_VALIDATE_INT
    );

    if (!$riderId || $riderId <= 0) {

        $errors[] = 'Invalid Rider account.';

    } elseif (disable_rider($pdo, $riderId, $adminId)) {

        flash('success', 'Rider account disabled successfully.');
        redirect('manage_users.php');

    } else {

        $errors[] = 'Unable to disable this Rider account.';
    }
}

$stmt = $pdo->query(
    "SELECT user_id, full_name, email, phone, account_status
     FROM users
     WHERE role = 'Rider'
     ORDER BY created_at DESC"
);

$riders = $stmt->fetchAll();

page_header('Manage users', 'users');
?>

<section class="panel">

    <h2>Rider account management</h2>

    <p class="muted">
        View Rider accounts and disable accounts when a Rider
        leaves the company.
    </p>

    <?php foreach ($errors as $error): ?>
        <div class="alert error">
            <?= e($error) ?>
        </div>
    <?php endforeach; ?>

    <div class="table-wrap">

        <table>
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Email</th>
                    <th>Phone</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>
            </thead>

            <tbody>

                <?php if (empty($riders)): ?>

                    <tr>
                        <td colspan="5" class="empty">
                            No Rider accounts found.
                        </td>
                    </tr>

                <?php else: ?>

                    <?php foreach ($riders as $rider): ?>

                        <tr>
                            <td><?= e($rider['full_name']) ?></td>
                            <td><?= e($rider['email']) ?></td>
                            <td><?= e($rider['phone']) ?></td>
                            <td><?= e($rider['account_status']) ?></td>

                            <td>

                                <?php if ($rider['account_status'] === 'Active'): ?>

                                    <form method="POST">

                                        <?= csrf_field() ?>

                                        <input
                                            type="hidden"
                                            name="rider_id"
                                            value="<?= (int)$rider['user_id'] ?>"
                                        >

                                        <button
                                            type="submit"
                                            class="btn"
                                            onclick="return confirm('Disable this Rider account?')"
                                        >
                                            Disable account
                                        </button>

                                    </form>

                                <?php else: ?>

                                    <span>Disabled</span>

                                <?php endif; ?>

                            </td>
                        </tr>

                    <?php endforeach; ?>

                <?php endif; ?>

            </tbody>
        </table>

    </div>

</section>

<?php page_footer(); ?>
