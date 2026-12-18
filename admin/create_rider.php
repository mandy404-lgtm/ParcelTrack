<?php
declare(strict_types=1);

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

require_role('Admin');

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf();

    $name = trim($_POST['full_name'] ?? '');
    $phone = preg_replace('/\D+/', '', $_POST['phone'] ?? '');
    $email = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';

    if ($name === '') {
        $errors[] = 'Please enter your full name.';
    } elseif (mb_strlen($name) > 100) {
        $errors[] = 'Full name must not exceed 100 characters.';
    } elseif (!preg_match('/^[a-zA-Z\s]+$/', $name)) {
        $errors[] = 'Full name may only contain letters and spaces. Numbers and special characters are not allowed.';
    }

    if (!preg_match('/^\d{10,11}$/', $phone)) {
        $errors[] = 'Phone number must contain 10 or 11 digits.';
    }

    if (
        !filter_var($email, FILTER_VALIDATE_EMAIL) ||
        strlen($email) > 254
    ) {
        $errors[] = 'Please enter a valid email address.';
    }


    if (!password_is_valid($password)) {
        $errors[] = 'Password must contain at least 10 characters, including letters and numbers.';
    }

    if (empty($errors)) {

        try {

            $stmt = $pdo->prepare(
                "INSERT INTO users
                (full_name, phone, email, password_hash, role)
                VALUES (?, ?, ?, ?, 'Rider')"
            );

            $stmt->execute([
                $name,
                $phone,
                $email,
                password_hash($password, PASSWORD_DEFAULT)
            ]);

            $newRiderId = (int)$pdo->lastInsertId();

            audit_log(
                $pdo,
                (int)$_SESSION['user']['user_id'],
                'USER_CREATED',
                'user',
                $newRiderId,
                'Admin created a Rider account'
            );

            flash('success', 'Rider account created successfully.');

            redirect('create_rider.php');
        } catch (PDOException $e) {

            if ($e->getCode() === '23000') {
                $errors[] = 'This email address is already registered.';
            } else {
                error_log($e->getMessage());
                $errors[] = 'Unable to create the Rider account.';
            }
        }
    }
}

page_header('Create rider account', 'riders');
?>

<section class="panel form-narrow">

    <h2>New Rider details</h2>

    <p class="muted" style="margin-bottom:25px;">
        Enter the information below to create a new Rider account.
    </p>

    <?php foreach ($errors as $error): ?>

        <div class="alert error">
            <?= e($error) ?>
        </div>

    <?php endforeach; ?>

    <form method="POST">

        <?= csrf_field() ?>

        <div class="form-group">
            <label for="full_name">Full name</label>

            <input
                class="field"
                type="text"
                id="full_name"
                name="full_name"
                maxlength="100"
                required
                value="<?= e($_POST['full_name'] ?? '') ?>">
        </div>

        <div class="form-group">
            <label for="phone">Phone number</label>

            <input
                class="field"
                type="tel"
                id="phone"
                name="phone"
                pattern="[0-9]{10,11}"
                maxlength="11"
                required
                value="<?= e($_POST['phone'] ?? '') ?>">
        </div>

        <div class="form-group">
            <label for="email">Email address</label>

            <input
                class="field"
                type="email"
                id="email"
                name="email"
                maxlength="254"
                required
                value="<?= e($_POST['email'] ?? '') ?>">
        </div>

        <div class="form-group">
            <label for="password">Temporary password</label>

            <div class="password-wrap">
                <input
                    class="field"
                    type="password"
                    id="password"
                    name="password"
                    autocomplete="new-password"
                    required>
                <button type="button" class="eye-btn" id="togglePassword"
                    aria-label="Show password" title="Show password">👁</button>
            </div>

            <div class="help-text">
                Temporary password must contain at least 10 characters,
                including letters and numbers. Provide it securely to the Rider.
            </div>
        </div>

        <button class="btn" type="submit">
            Create Rider account
        </button>

    </form>

</section>

<script>
    document.getElementById('togglePassword').addEventListener('click', function() {
        const input = document.getElementById('password');
        const show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        this.textContent = show ? '🙈' : '👁';
        this.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
        this.title = show ? 'Hide password' : 'Show password';
    });
</script>

<?php page_footer(); ?>
