<?php

declare(strict_types=1);

require_once __DIR__ . '/csrf.php';

/**
 * Escape output to prevent HTML injection.
 */
function e(?string $value): string
{
    return htmlspecialchars(
        $value ?? '',
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

/**
 * Redirect to another page.
 */
function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

/**
 * Store a flash message.
 */
function flash(string $type, string $message): void
{
    $_SESSION['flash'] = [
        'type' => $type,
        'message' => $message
    ];
}

/**
 * Retrieve and remove a flash message.
 */
function get_flash(): ?array
{
    $message = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);

    return is_array($message) ? $message : null;
}

/**
 * Validate password requirements.
 */
function password_is_valid(string $password): bool
{
    return strlen($password) >= 10
        && preg_match('/[A-Za-z]/', $password) === 1
        && preg_match('/[0-9]/', $password) === 1;
}

/**
 * Safely truncate text without requiring mbstring.
 */
function safe_substr(string $value, int $length): string
{
    if (function_exists('mb_substr')) {
        return mb_substr($value, 0, $length, 'UTF-8');
    }

    return substr($value, 0, $length);
}

/**
 * Keyed hash (HMAC-SHA256) of the visitor's IP address.
 * The secret key comes from config/database.local.php ('hmac_key'),
 * which is excluded from Git. The IP is read from REMOTE_ADDR only.
 */
function ip_hash(): string
{
    static $key = null;

    if ($key === null) {
        $config = require __DIR__ . '/../config/database.local.php';
        $key = (string)($config['hmac_key'] ?? '');

        if ($key === '') {
            throw new RuntimeException('HMAC key is not configured.');
        }
    }

    return hash_hmac('sha256', $_SERVER['REMOTE_ADDR'] ?? 'unknown', $key);
}

/**
 * Record an audit event.
 */
function audit_log(
    PDO $pdo,
    ?int $userId,
    string $event,
    ?string $targetType = null,
    ?int $targetId = null,
    string $description = ''
): void {

    $allowedEvents = [
        'LOGIN_SUCCESS',
        'LOGIN_FAILED',
        'LOGOUT',
        'PASSWORD_CHANGED',
        'PASSWORD_RESET_REQUESTED',
        'PASSWORD_RESET_COMPLETED',
        'USER_CREATED',
        'USER_DISABLED',
        'PARCEL_REGISTERED',
        'PARCEL_ACCESS_DENIED',
        'TRACKING_RATE_LIMITED',
        'PARCEL_ASSIGNED',
        'PARCEL_STATUS_CHANGED',
        'PROOF_UPLOADED',
        'UPLOAD_REJECTED'
    ];

    if (!in_array($event, $allowedEvents, true)) {
        return;
    }

    // Do not store raw passwords, tokens or email contents
    // in audit descriptions.
    $description = preg_replace(
        '/(password|token|secret)\s*[:=]\s*\S+/i',
        '$1=[REDACTED]',
        $description
    ) ?? '';

    $description = safe_substr($description, 255);

    try {

        $ipHash = ip_hash();

        $stmt = $pdo->prepare(
            'INSERT INTO audit_logs
            (
                user_id,
                event_type,
                target_type,
                target_id,
                ip_hash,
                description
            )
            VALUES (?, ?, ?, ?, ?, ?)'
        );

        $stmt->execute([
            $userId,
            $event,
            $targetType,
            $targetId,
            $ipHash,
            $description
        ]);
    } catch (Throwable $exception) {

        // Audit failures (database error or missing HMAC key)
        // must not expose details to visitors or break the page.
        error_log('ParcelTrack audit logging failed: ' .
            $exception->getMessage());
    }
}

/**
 * Render the shared application header and sidebar.
 */
function page_header(
    string $title,
    string $active = '',
    string $root = '../',
    string $dashboard = 'dashboard.php'
): void {

    $user = $_SESSION['user'] ?? [];

    $name = $user['full_name'] ?? 'User';
    $role = $user['role'] ?? '';

    echo '<!DOCTYPE html>';
    echo '<html lang="en"><head>';
    echo '<meta charset="UTF-8">';
    echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<title>' . e($title) . ' | ParcelTrack</title>';
    echo '<link rel="stylesheet" href="' .
        e($root) . 'assets/css/app.css">';
    echo '</head><body>';

    echo '<div class="app-shell">';
    echo '<aside class="sidebar">';

    echo '<a class="brand" href="' . e($dashboard) . '">';
    echo '<span class="brand-mark">◇</span>ParcelTrack</a>';

    echo '<div class="side-caption">WORKSPACE</div>';
    echo '<nav class="side-nav">';

    echo '<a class="' .
        ($active === 'dashboard' ? 'active' : '') .
        '" href="' . e($dashboard) . '">▦ &nbsp; Dashboard</a>';

    if ($role === 'Seller') {

        echo '<a class="' .
            ($active === 'register' ? 'active' : '') .
            '" href="register_parcel.php">＋ &nbsp; Register parcel</a>';

        echo '<a class="' .
            ($active === 'parcels' ? 'active' : '') .
            '" href="my_parcels.php">▤ &nbsp; My parcels</a>';
    }

    if ($role === 'Admin') {

        echo '<a class="' .
            ($active === 'riders' ? 'active' : '') .
            '" href="create_rider.php">＋ &nbsp; Create rider</a>';

        echo '<a class="' .
            ($active === 'users' ? 'active' : '') .
            '" href="manage_users.php">♙ &nbsp; Manage users</a>';
                    echo '<a class="' . ($active === 'assign' ? 'active' : '') . '" href="assign_parcels.php">⇄ &nbsp; Assign parcels</a>';
        echo '<a class="' . ($active === 'all_parcels' ? 'active' : '') . '" href="parcels.php">▤ &nbsp; All parcels</a>';
    }

    
    if ($role === 'Rider') {
        echo '<a class="' . ($active === 'deliveries' ? 'active' : '') . '" href="my_deliveries.php">⛟ &nbsp; My deliveries</a>';
    }

    echo '<a href="' . e($root) .
        'change_password.php">⚙ &nbsp; Change password</a>';

    echo '</nav>';

    echo '<div class="sidebar-bottom">';
    echo '<div class="user-chip">';

    $initial = strtoupper(substr((string)$name, 0, 1));

    echo '<span class="avatar">' . e($initial) . '</span>';

    echo '<span><b>' . e($name) . '</b>';
    echo '<small>' . e($role) . '</small></span>';

    echo '</div>';

    echo '<form method="POST" action="' .
        e($root) . 'logout.php">';

    echo csrf_field();

    echo '<button type="submit" class="logout-link">
        ↪ &nbsp; Sign out
    </button>';

    echo '</form>';

    echo '</div></aside>';

    echo '<main class="main-content">';

    echo '<header class="topbar"><div>';
    echo '<span class="eyebrow">PARCEL OPERATIONS</span>';
    echo '<h1>' . e($title) . '</h1>';
    echo '</div>';

    echo '<div class="topbar-user">Signed in as <b>' .
        e($name) . '</b></div>';

    echo '</header>';

    $message = get_flash();

    if ($message) {

        $allowedTypes = ['success', 'error', 'warning', 'info'];

        $type = in_array(
            $message['type'] ?? '',
            $allowedTypes,
            true
        ) ? $message['type'] : 'info';

        echo '<div class="alert ' . e($type) . '">';
        echo e($message['message'] ?? '');
        echo '</div>';
    }
}

/**
 * Disable an active rider account.
 */
function disable_rider(
    PDO $pdo,
    int $riderId,
    int $adminId
): bool {

    if ($riderId <= 0 || $adminId <= 0) {
        return false;
    }

    if ($riderId === $adminId) {
        return false;
    }

    try {

        $stmt = $pdo->prepare(
            "UPDATE users
             SET account_status = 'Disabled'
             WHERE user_id = ?
               AND role = 'Rider'
               AND account_status = 'Active'"
        );

        $stmt->execute([$riderId]);

        if ($stmt->rowCount() !== 1) {
            return false;
        }

        audit_log(
            $pdo,
            $adminId,
            'USER_DISABLED',
            'user',
            $riderId,
            'Admin disabled a Rider account'
        );

        return true;
    } catch (PDOException $exception) {

        error_log(
            'ParcelTrack rider disable failed: ' .
                $exception->getMessage()
        );

        return false;
    }
}

/**
 * Render the shared application footer.
 */
function page_footer(): void
{
    echo '</main></div></body></html>';
}
