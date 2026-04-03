<?php

require_once __DIR__ . '/includes/bootstrap.php';

if (isset($_GET['action']) && $_GET['action'] === 'logout') {
    admin_logout();
    admin_set_flash('success', 'You have been logged out of the admin portal.');
    admin_redirect(admin_url('login.php'));
}

if (admin_current_user() !== null) {
    admin_redirect(admin_url('index.php'));
}

$errorMessage = null;
$successMessage = admin_get_flash('success');
$email = '';

if (admin_is_post()) {
    $email = strtolower(trim($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if ($email === '' || $password === '') {
        $errorMessage = 'Please enter both your admin email and password.';
    } else {
        try {
            $statement = db()->prepare('SELECT * FROM admins WHERE email = :email AND status = :status LIMIT 1');
            $statement->execute([
                'email' => $email,
                'status' => 'active',
            ]);
            $admin = $statement->fetch();

            if ($admin !== false && password_verify($password, (string) $admin['password'])) {
                admin_login($admin);
                admin_redirect(admin_url('index.php'));
            }

            $errorMessage = 'Invalid admin credentials.';
        } catch (Throwable $exception) {
            $errorMessage = 'Admin schema is not ready yet. Please import admin/seed_admin.sql first.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Login | AGAPE</title>
    <link rel="stylesheet" href="<?= h(admin_url('assets/css/admin_style.css')); ?>">
</head>
<body class="admin-login-page">
    <div class="admin-login-shell">
        <section class="admin-login-branding">
            <span class="admin-login-kicker">AGAPE Academy</span>
            <h1>Admin Portal</h1>
            <p>Central oversight for students, teachers, attendance, enrollment, and finance across the school.</p>
        </section>

        <section class="admin-login-card">
            <div class="admin-login-header">
                <span class="admin-logo">A</span>
                <div>
                    <strong>AGAPE | Admin Portal</strong>
                    <p>Sign in with your admin account</p>
                </div>
            </div>

            <?php if ($successMessage !== null): ?>
                <div class="admin-alert admin-alert-success"><?= h($successMessage); ?></div>
            <?php endif; ?>

            <?php if ($errorMessage !== null): ?>
                <div class="admin-alert admin-alert-error"><?= h($errorMessage); ?></div>
            <?php endif; ?>

            <form method="post" class="admin-form-grid" novalidate>
                <div class="admin-form-field">
                    <label for="email">Email Address</label>
                    <input type="email" id="email" name="email" value="<?= h($email); ?>" required>
                </div>

                <div class="admin-form-field">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password" required>
                </div>

                <button type="submit" class="admin-button admin-button-primary admin-button-block">Login</button>
            </form>
        </section>
    </div>
</body>
</html>
