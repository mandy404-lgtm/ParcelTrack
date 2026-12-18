<?php

declare(strict_types=1);

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/tracking.php';

// Re-apply after session_start() in csrf.php so session.cache_limiter does not strip max-age=0
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

$input = isset($_GET['tn']);
$tn = is_string($_GET['tn'] ?? null) ? strtoupper(trim($_GET['tn'])) : '';

$history = null;      // null = nothing searched, [] = not found
$message = '';
$messageType = 'error';

if ($input) {

    try {
        // 1. Rate limit first, so every lookup attempt is counted
        if (!tracking_lookup_allowed($pdo)) {
            http_response_code(429);
            $message = 'Too many lookups. Please try again in a few minutes.';

        // 2. Strict format check BEFORE touching the parcels table
        } elseif (!preg_match('/^KC[A-Z0-9]{12}$/', $tn)) {
            http_response_code(404);
            $message = 'Tracking number not found.';

        } else {
            // 3. Only status and time are selected: never name, phone or address
            $stmt = $pdo->prepare(
                'SELECT h.status, h.changed_at
                 FROM parcel_status_history h
                 INNER JOIN parcels p ON p.parcel_id = h.parcel_id
                 WHERE p.tracking_number = ?
                 ORDER BY h.changed_at ASC, h.history_id ASC'
            );
            $stmt->execute([$tn]);
            $history = $stmt->fetchAll();

            if (empty($history)) {
                http_response_code(404);
                $message = 'Tracking number not found.';   // same text as wrong format
                $history = null;
            }
        }

    } catch (PDOException $e) {
        error_log('ParcelTrack public tracking failed: ' . $e->getMessage());
        http_response_code(500);
        $message = 'The tracking service is temporarily unavailable. Please try again later.';
        $history = null;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Track Parcel | ParcelTrack</title>
    <link rel="stylesheet" href="assets/css/app.css">
</head>
<body>

<div style="max-width:700px;margin:60px auto;padding:20px;">

    <a href="login.php">← Staff sign in</a>

    <div class="panel" style="margin-top:25px;">

        <div class="eyebrow">PUBLIC TRACKING</div>
        <h1 style="margin:12px 0 10px;">Track your parcel</h1>
        <p class="muted" style="margin-bottom:25px;">
            Enter your tracking number to see the delivery status.
        </p>

        <?php if ($message): ?>
            <div class="alert <?= e($messageType) ?>"><?= e($message) ?></div>
        <?php endif; ?>

        <form method="GET" action="track.php" style="display:flex;gap:12px;flex-wrap:wrap;">
            <label for="tracking_number" style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;">Tracking number</label>
            <input class="field" id="tracking_number" style="flex:1;min-width:220px;" type="text" name="tn"
                   maxlength="14" placeholder="e.g. KCABC123XYZ456" required
                   value="<?= e($tn) ?>">
            <button class="btn" type="submit">Track</button>
        </form>

        <?php if (is_array($history)): ?>
            <h2 style="margin-top:30px;">Status history</h2>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr><th>Status</th><th>Date</th><th>Time</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($history as $row): ?>
                            <tr>
                                <td><?= e($row['status']) ?></td>
                                <td><?= e(substr((string)$row['changed_at'], 0, 10)) ?></td>
                                <td><?= e(substr((string)$row['changed_at'], 11, 8)) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

    </div>
</div>

</body>
</html>