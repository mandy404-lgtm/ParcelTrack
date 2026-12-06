<?php
declare(strict_types=1);

/*
 * ParcelTrack - Module 3 helpers (Delivery Update and Admin Dashboard)
 * Owner: Member 3
 *
 * Used by:
 *   admin/assign_parcels.php, admin/parcels.php, admin/parcel_view.php,
 *   admin/view_proof.php, admin/dashboard.php,
 *   rider/my_deliveries.php, rider/update_parcel.php,
 *   scripts/purge_old_proofs.php
 */

require_once __DIR__ . '/functions.php';

/** Every status a parcel can have, in delivery order. */
const PARCEL_STATUSES = [
    'Registered',
    'Assigned',
    'Out for Delivery',
    'Delivered',
    'Failed',
];

/**
 * Allowed status flow for Riders (server-side whitelist).
 * current status => statuses the Rider may move it to.
 */
const RIDER_TRANSITIONS = [
    'Assigned'         => ['Out for Delivery'],
    'Out for Delivery' => ['Delivered', 'Failed'],
];

/** The outcome statuses that must come with one proof-of-delivery photo. */
const PROOF_REQUIRED_STATUSES = ['Delivered', 'Failed'];

/** Statuses from which the Admin may assign or reassign a parcel. */
const ASSIGNABLE_STATUSES = ['Registered', 'Assigned'];

/** Upload limits. */
const PROOF_MAX_BYTES  = 5 * 1024 * 1024;   // 5 MB
const PROOF_MAX_SIDE   = 6000;              // pixels per side
const PROOF_MAX_PIXELS = 25000000;          // 25 megapixels (decompression-bomb guard)

/**
 * Is the Rider allowed to move a parcel from $from to $to?
 */
function rider_can_change_status(string $from, string $to): bool
{
    return in_array($to, RIDER_TRANSITIONS[$from] ?? [], true);
}

/**
 * Coloured status label. The CSS class comes from a fixed list,
 * never from the database value itself.
 */
function status_badge(string $status): string
{
    $classes = [
        'Registered'       => 'registered',
        'Assigned'         => 'assigned',
        'Out for Delivery' => 'out',
        'Delivered'        => 'delivered',
        'Failed'           => 'failed',
    ];
    $class = $classes[$status] ?? 'unknown';

    return '<span class="badge badge-' . $class . '">' . e($status) . '</span>';
}

/**
 * Count parcels by status for the Admin dashboard.
 * Always returns all five statuses (0 when none).
 */
function parcel_status_summary(PDO $pdo): array
{
    $summary = array_fill_keys(PARCEL_STATUSES, 0);

    $rows = $pdo->query(
        'SELECT current_status, COUNT(*) AS total
         FROM parcels
         GROUP BY current_status'
    )->fetchAll();

    foreach ($rows as $row) {
        if (array_key_exists($row['current_status'], $summary)) {
            $summary[$row['current_status']] = (int)$row['total'];
        }
    }

    return $summary;
}

/**
 * Change a parcel's current status and add a row to its status history
 * (who changed it is stored; the date and time come from the database).
 * Must be called inside a transaction.
 */
function record_status_change(PDO $pdo, int $parcelId, string $status, int $userId): void
{
    if (!in_array($status, PARCEL_STATUSES, true)) {
        throw new InvalidArgumentException('Unknown parcel status.');
    }

    $pdo->prepare(
        'UPDATE parcels SET current_status = ? WHERE parcel_id = ?'
    )->execute([$status, $parcelId]);

    $pdo->prepare(
        'INSERT INTO parcel_status_history (parcel_id, status, changed_by_user_id)
         VALUES (?, ?, ?)'
    )->execute([$parcelId, $status, $userId]);
}

/**
 * Some versions of the group schema store which Admin made an assignment.
 * Returns that column name if it exists, otherwise null.
 * The name is only ever taken from the fixed list below.
 */
function assignment_admin_column(PDO $pdo): ?string
{
    static $column = false;

    if ($column === false) {
                $column = null;
        $candidates = ['assigned_by', 'assigned_by_user_id', 'admin_id'];

        $stmt = $pdo->prepare(
            "SELECT COLUMN_NAME
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'parcel_assignments'
               AND COLUMN_NAME IN (?, ?, ?)"
        );
        $stmt->execute($candidates);
        $found = $stmt->fetchAll(PDO::FETCH_COLUMN);

        // Use the first match from the fixed whitelist (never user input).
        foreach ($candidates as $candidate) {
            if (in_array($candidate, $found, true)) {
                $column = $candidate;
                break;
            }
        }
    }

    return $column;
}

/* ------------------------------------------------------------------
 * Proof-of-delivery photo storage (outside the web root)
 * ------------------------------------------------------------------ */

/**
 * Folder where proof photos are stored.
 * Set 'proof_upload_dir' in config/database.local.php, for example
 *   'proof_upload_dir' => 'C:/xampp/parceltrack_private/proofs',
 * Default: <xampp>/parceltrack_private/proofs (beside htdocs, not inside it).
 */
function proof_upload_dir(): string
{
    static $dir = null;

    if ($dir === null) {
        $config = require __DIR__ . '/../config/database.local.php';
        $dir = (string)($config['proof_upload_dir'] ?? '');

        if ($dir === '') {
            // includes -> parceltrack -> htdocs -> xampp
            $dir = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR
                . 'parceltrack_private' . DIRECTORY_SEPARATOR . 'proofs';
        }

        $dir = rtrim($dir, '/\\');

        if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new RuntimeException('Proof upload folder cannot be created.');
        }

        // Refuse to store uploads anywhere the web server can serve directly.
        // (realpath('') would return the current folder, so skip when empty, e.g. CLI.)
        $docRootSetting = (string)($_SERVER['DOCUMENT_ROOT'] ?? '');
        $docRoot = $docRootSetting !== '' ? realpath($docRootSetting) : false;
        $real    = realpath($dir);
        if ($docRoot !== false && $real !== false) {
            $a = strtolower(str_replace('\\', '/', $real)) . '/';
            $b = strtolower(str_replace('\\', '/', $docRoot)) . '/';
            if (str_starts_with($a, $b)) {
                throw new RuntimeException('Proof upload folder is inside the web root.');
            }
        }

        $dir = $real !== false ? $real : $dir;
    }

    return $dir;
}

/**
 * Full path of a stored proof photo, or null if the stored name is not
 * one this module could have generated (prevents path traversal).
 */
function proof_file_path(string $storedName): ?string
{
    if (!preg_match('/^[a-f0-9]{32}\.(jpg|png)$/', $storedName)) {
        return null;
    }

    return proof_upload_dir() . DIRECTORY_SEPARATOR . $storedName;
}

/**
 * Check an uploaded proof photo.
 *
 * Checks, in order: one file only, PHP upload errors, real HTTP upload,
 * size, file name (one .jpg/.jpeg/.png extension, no "shell.php.jpg"),
 * real file signature (magic bytes), image decoder, finfo MIME type,
 * dimensions, and embedded PHP code.
 *
 * Returns [null, ['tmp' => ..., 'mime' => ..., 'ext' => ..., 'size' => ...]]
 * when valid, or ['user-facing error', null] when rejected.
 */
function validate_proof_upload(mixed $file, bool $checkIsUploaded = true): array
{
    $reject = 'Only JPG or PNG photos are accepted.';

    if (!is_array($file) || !isset($file['error'], $file['tmp_name'], $file['name'], $file['size'])
        || is_array($file['error'])) {
        return ['Please upload exactly one photo.', null];
    }

    switch ((int)$file['error']) {
        case UPLOAD_ERR_OK:
            break;
        case UPLOAD_ERR_NO_FILE:
            return ['Please choose a proof-of-delivery photo.', null];
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE:
            return ['The photo is too large. The maximum size is 5 MB.', null];
        default:
            error_log('ParcelTrack proof upload error code: ' . (int)$file['error']);
            return ['The photo could not be uploaded. Please try again.', null];
    }

    $tmp = (string)$file['tmp_name'];

    if ($checkIsUploaded && !is_uploaded_file($tmp)) {
        return ['The photo could not be uploaded. Please try again.', null];
    }

    $size = filesize($tmp);
    if ($size === false || $size <= 0) {
        return [$reject, null];
    }
    if ($size > PROOF_MAX_BYTES) {
        return ['The photo is too large. The maximum size is 5 MB.', null];
    }

    // File name: safe characters only and it must end in .jpg/.jpeg/.png.
    // Any hidden executable extension ("shell.php.jpg") is rejected.
    $name = basename((string)$file['name']);
    if (!preg_match('/^[A-Za-z0-9 _().\-]{1,120}\.(jpe?g|png)$/i', $name, $m)) {
        return [$reject, null];
    }
    if (preg_match('/\.(php\d*|phtml|phar|pht|phps|cgi|pl|py|asp|aspx|jsp|exe|sh|bat|html?|svg|js|htaccess)(\.|$)/i', $name)) {
        return [$reject, null];
    }
    $nameType = strtolower($m[1]) === 'png' ? 'png' : 'jpg';

    // Real file signature (magic bytes), independent of the name.
    $handle = fopen($tmp, 'rb');
    if ($handle === false) {
        return ['The photo could not be uploaded. Please try again.', null];
    }
    $head = (string)fread($handle, 8);
    fclose($handle);

    if (str_starts_with($head, "\xFF\xD8\xFF")) {
        $realType = 'jpg';
    } elseif ($head === "\x89PNG\r\n\x1A\n") {
        $realType = 'png';
    } else {
        return [$reject, null];
    }

    if ($realType !== $nameType) {
        return [$reject, null];
    }

    // The image must actually decode as that type.
    $info = @getimagesize($tmp);
    $expectedImageType = $realType === 'png' ? IMAGETYPE_PNG : IMAGETYPE_JPEG;
    if ($info === false || $info[2] !== $expectedImageType) {
        return [$reject, null];
    }

    [$width, $height] = $info;
    if ($width < 1 || $height < 1
        || $width > PROOF_MAX_SIDE || $height > PROOF_MAX_SIDE
        || $width * $height > PROOF_MAX_PIXELS) {
        return ['The photo dimensions are not allowed.', null];
    }

    $mime = $realType === 'png' ? 'image/png' : 'image/jpeg';

    // Extra MIME check when the fileinfo extension is available.
    if (class_exists('finfo')) {
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        if ($finfo->file($tmp) !== $mime) {
            return [$reject, null];
        }
    }

    // Reject image/PHP polyglots (valid picture with PHP code hidden inside).
    $content = (string)file_get_contents($tmp);
    if (preg_match('/<\?php|<script/i', $content)) {
        return [$reject, null];
    }

    return [null, [
        'tmp'  => $tmp,
        'mime' => $mime,
        'ext'  => $realType,
        'size' => $size,
    ]];
}

/**
 * Save a validated photo under a random name outside the web root.
 * When the GD extension is enabled the picture is re-encoded, which
 * removes hidden data and EXIF metadata such as GPS location.
 *
 * Returns the stored file name (e.g. "9f2c...e1.jpg").
 */
function store_proof_photo(array $upload, bool $isUploadedFile = true): string
{
    $storedName = bin2hex(random_bytes(16)) . '.' . $upload['ext'];
    $target = proof_upload_dir() . DIRECTORY_SEPARATOR . $storedName;

    $canReencode = $upload['ext'] === 'png'
        ? function_exists('imagecreatefrompng')
        : function_exists('imagecreatefromjpeg');

    if ($canReencode) {
        $image = $upload['ext'] === 'png'
            ? @imagecreatefrompng($upload['tmp'])
            : @imagecreatefromjpeg($upload['tmp']);

        if ($image === false) {
            throw new RuntimeException('Image could not be decoded.');
        }

        // Phone photos store rotation in EXIF, which re-encoding removes,
        // so apply it to the pixels first.
        if ($upload['ext'] === 'jpg' && function_exists('exif_read_data')) {
            $exif = @exif_read_data($upload['tmp']);
            $angle = [3 => 180, 6 => -90, 8 => 90][(int)($exif['Orientation'] ?? 1)] ?? 0;
            if ($angle !== 0) {
                $rotated = imagerotate($image, $angle, 0);
                if ($rotated !== false) {
                    imagedestroy($image);
                    $image = $rotated;
                }
            }
        }

        if ($upload['ext'] === 'png') {
            imagesavealpha($image, true);
            $ok = imagepng($image, $target, 6);
        } else {
            $ok = imagejpeg($image, $target, 85);
        }
        imagedestroy($image);

        if (!$ok) {
            throw new RuntimeException('Image could not be saved.');
        }
    } else {
        $ok = $isUploadedFile
            ? move_uploaded_file($upload['tmp'], $target)
            : copy($upload['tmp'], $target);

        if (!$ok) {
            throw new RuntimeException('Image could not be moved.');
        }
    }

    @chmod($target, 0600);

    return $storedName;
}
