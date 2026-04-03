<?php
declare(strict_types=1);

require_once __DIR__ . '/../db/config.php';

if (current_guardian() !== null) {
    redirect(app_url('dashboard.php'));
}

$errorMessage = null;
$successMessage = get_flash('success');
$email = '';

if (is_post_request()) {
    $email = strtolower(trim($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $rememberMe = isset($_POST['remember_me']);

    if ($email === '' || $password === '') {
        $errorMessage = 'Please enter both your email address and password.';
    } else {
        $statement = db()->prepare('SELECT * FROM guardians WHERE email = :email LIMIT 1');
        $statement->execute(['email' => $email]);
        $guardian = $statement->fetch();

        if ($guardian !== false && password_verify($password, (string) $guardian['password'])) {
            login_guardian($guardian, $rememberMe);
            redirect(app_url('dashboard.php'));
        }

        $errorMessage = 'Invalid email or password.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login | AGAPE Guardian Portal</title>
    <link rel="stylesheet" href="<?= h(app_url('assets/css/style.css')); ?>">
</head>
<body class="auth-page">
    <main class="auth-layout">
        <section class="auth-showcase">
            <div class="auth-showcase-content">
                <span class="auth-kicker">AGAPE Academy</span>
                <h1>Guardian Portal</h1>
                <p>Stay informed with your student's academic progress, financial schedule, and attendance records in one place.</p>
            </div>
        </section>

        <section class="auth-panel">
            <div class="auth-card">
                <div class="auth-card-header">
                    <div class="portal-brand auth-brand">
                        <span class="portal-logo">A</span>
                        <div class="portal-brand-copy">
                            <p class="portal-name">AGAPE | Guardian Portal</p>
                            <span class="portal-subtitle">Welcome back</span>
                        </div>
                    </div>
                    <h2>Login</h2>
                    <p>Enter your portal credentials to continue.</p>
                </div>

                <?php if ($successMessage !== null): ?>
                    <div class="alert alert-success"><?= h($successMessage); ?></div>
                <?php endif; ?>

                <?php if ($errorMessage !== null): ?>
                    <div class="alert alert-error"><?= h($errorMessage); ?></div>
                <?php endif; ?>

                <form method="post" class="auth-form" novalidate>
                    <div class="form-field">
                        <label for="email">Email Address</label>
                        <input type="email" id="email" name="email" value="<?= h($email); ?>" required>
                    </div>

                    <div class="form-field">
                        <label for="password">Password</label>
                        <input type="password" id="password" name="password" required>
                    </div>

                    <label class="checkbox-field">
                        <input type="checkbox" name="remember_me" value="1">
                        <span>Remember Me</span>
                    </label>

                    <button type="submit" class="button button-primary button-block">Login</button>
                </form>

                <p class="auth-footer-text">
                    Need an account?
                    <a href="<?= h(app_url('auth/register.php')); ?>">Sign up here</a>
                </p>
            </div>
        </section>
    </main>
</body>
</html>
