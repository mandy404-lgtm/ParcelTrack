<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/tracking.php';

require_role('Seller');

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header('Cache-Control: private, no-store, no-cache, must-revalidate');
header('Pragma: no-cache');

$sellerId = (int)$_SESSION['user']['user_id'];
$errors = [];
$old = ['recipient_name' => '', 'recipient_phone' => '', 'delivery_address' => '', 'weight_kg' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf();

    [$errors, $clean] = validate_parcel_input($_POST);
    $old = $clean;

    if (empty($errors)) {

        $parcelId = 0;
        $saved = false;

        // Retry if the random tracking number collides (very unlikely)
        for ($attempt = 0; $attempt < 5 && !$saved; $attempt++) {

            $tracking = generate_tracking_number();

            try {
                $pdo->beginTransaction();

                $stmt = $pdo->prepare(
                    'INSERT INTO parcels
                     (tracking_number, seller_id, recipient_name,
                      recipient_phone, delivery_address, weight_kg)
                     VALUES (?, ?, ?, ?, ?, ?)'
                );
                $stmt->execute([
                    $tracking,
                    $sellerId,
                    $clean['recipient_name'],
                    $clean['recipient_phone'],
                    $clean['delivery_address'],
                    $clean['weight_kg'],
                ]);

                $parcelId = (int)$pdo->lastInsertId();

                $stmt = $pdo->prepare(
                    "INSERT INTO parcel_status_history
                     (parcel_id, status, changed_by_user_id)
                     VALUES (?, 'Registered', ?)"
                );
                $stmt->execute([$parcelId, $sellerId]);

                $pdo->commit();
                $saved = true;

            } catch (PDOException $e) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                // 1062 = duplicate tracking number: try again
                $isDuplicate = ($e->errorInfo[1] ?? 0) === 1062;

                if (!$isDuplicate) {
                    error_log('ParcelTrack register parcel failed: ' . $e->getMessage());
                    break;
                }
            }
        }

        if ($saved) {
            audit_log(
                $pdo,
                $sellerId,
                'PARCEL_REGISTERED',
                'parcel',
                $parcelId,
                'Seller registered a parcel'      // no address, no name
            );

            redirect('parcel_created.php?id=' . $parcelId);
        }

        http_response_code(500);
        $errors[] = 'Unable to register the parcel. Please try again.';
    }
}

page_header('Register parcel', 'register');
seller_nav();
?>

<section class="panel form-narrow">

    <h2>New parcel details</h2>

    <?php foreach ($errors as $error): ?>
        <div class="alert error"><?= e($error) ?></div>
    <?php endforeach; ?>

    <form method="POST" action="register_parcel.php">

        <?= csrf_field() ?>

        <div class="form-group">
            <label for="recipient_name">Recipient name</label>
            <input class="field" type="text" id="recipient_name"
                   name="recipient_name" maxlength="100" required
                   value="<?= e($old['recipient_name']) ?>">
        </div>

        <div class="form-group">
            <label for="recipient_phone">Recipient phone</label>
            <input class="field" type="tel" id="recipient_phone"
                   name="recipient_phone" maxlength="13"
                   placeholder="e.g. 0123456789" required
                   value="<?= e($old['recipient_phone']) ?>">
        </div>

        <div class="form-group">
            <label for="delivery_address">Delivery address</label>
            <input class="field" type="text" id="delivery_address"
                   name="delivery_address" maxlength="255" required
                   value="<?= e($old['delivery_address']) ?>">
        </div>

        <div class="form-group">
            <label for="weight_kg">Weight (kg)</label>
            <input class="field" type="text" id="weight_kg"
                   name="weight_kg" maxlength="6" inputmode="decimal"
                   placeholder="e.g. 2.5" required
                   value="<?= e($old['weight_kg']) ?>">
            <div class="help-text">More than 0 and at most 70 kg.</div>
        </div>

        <button class="btn" type="submit">Register parcel</button>

    </form>

</section>

<?php page_footer(); ?>