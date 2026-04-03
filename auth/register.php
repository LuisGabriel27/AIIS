<?php
declare(strict_types=1);

require_once __DIR__ . '/../db/config.php';

if (current_guardian() !== null) {
    redirect(app_url('dashboard.php'));
}

$errors = [];
$firstName = '';
$lastName = '';
$email = '';
$studentCode = '';

if (is_post_request()) {
    $firstName = trim($_POST['first_name'] ?? '');
    $lastName = trim($_POST['last_name'] ?? '');
    $email = strtolower(trim($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $confirmPassword = (string) ($_POST['confirm_password'] ?? '');
    $studentCode = strtoupper(trim($_POST['student_code'] ?? ''));

    if ($firstName === '' || $lastName === '' || $email === '' || $password === '' || $confirmPassword === '' || $studentCode === '') {
        $errors[] = 'Please complete all required fields.';
    }

    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please provide a valid email address.';
    }

    if ($password !== $confirmPassword) {
        $errors[] = 'Password and confirm password do not match.';
    }

    $student = null;
    $linkedGuardian = null;

    if ($studentCode !== '') {
        $studentStatement = db()->prepare(
            'SELECT s.id, s.guardian_id, g.email AS guardian_email, g.password AS guardian_password
             FROM students s
             LEFT JOIN guardians g ON g.id = s.guardian_id
             WHERE s.student_code = :student_code
             LIMIT 1'
        );
        $studentStatement->execute(['student_code' => $studentCode]);
        $student = $studentStatement->fetch();

        if ($student === false) {
            $errors[] = 'The provided Student ID does not exist in the system.';
        } elseif ($student['guardian_id'] !== null) {
            $linkedGuardian = [
                'id' => (int) $student['guardian_id'],
                'email' => (string) ($student['guardian_email'] ?? ''),
                'password' => (string) ($student['guardian_password'] ?? ''),
            ];

            if (strtolower($linkedGuardian['email']) !== $email) {
                $errors[] = 'This student is already linked to another guardian account.';
            } elseif (!str_starts_with($linkedGuardian['password'], 'PENDING::')) {
                $errors[] = 'This student is already linked to an active guardian account.';
            }
        }
    }

    if ($email !== '' && $student !== false) {
        $emailStatement = db()->prepare('SELECT id FROM guardians WHERE email = :email LIMIT 1');
        $emailStatement->execute(['email' => $email]);
        $emailGuardian = $emailStatement->fetch();

        if ($emailGuardian !== false && ($linkedGuardian === null || (int) $emailGuardian['id'] !== $linkedGuardian['id'])) {
            $errors[] = 'That email address is already in use.';
        }
    }

    if ($errors === [] && $student !== false && $student !== null) {
        $passwordHash = password_hash($password, PASSWORD_DEFAULT);

        if ($linkedGuardian !== null) {
            $updateGuardian = db()->prepare(
                'UPDATE guardians
                 SET first_name = :first_name,
                     last_name = :last_name,
                     email = :email,
                     password = :password,
                     remember_token = NULL
                 WHERE id = :id'
            );
            $updateGuardian->execute([
                'first_name' => $firstName,
                'last_name' => $lastName,
                'email' => $email,
                'password' => $passwordHash,
                'id' => $linkedGuardian['id'],
            ]);
        } else {
            $insertGuardian = db()->prepare(
                'INSERT INTO guardians (first_name, last_name, email, password)
                 VALUES (:first_name, :last_name, :email, :password)'
            );
            $insertGuardian->execute([
                'first_name' => $firstName,
                'last_name' => $lastName,
                'email' => $email,
                'password' => $passwordHash,
            ]);

            $guardianId = (int) db()->lastInsertId();

            $linkStudent = db()->prepare('UPDATE students SET guardian_id = :guardian_id WHERE id = :student_id');
            $linkStudent->execute([
                'guardian_id' => $guardianId,
                'student_id' => (int) $student['id'],
            ]);
        }

        set_flash('success', 'Registration successful. You can now sign in to the portal.');
        redirect(app_url('auth/login.php'));
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register | AGAPE Guardian Portal</title>
    <link rel="stylesheet" href="<?= h(app_url('assets/css/style.css')); ?>">
</head>
<body class="auth-page">
    <main class="auth-layout auth-layout-register">
        <section class="auth-showcase">
            <div class="auth-showcase-content">
                <span class="auth-kicker">New Guardian Account</span>
                <h1>Create Portal Access</h1>
                <p>Register with your student's existing Student ID to link your account to attendance, billing, and academic updates.</p>
            </div>
        </section>

        <section class="auth-panel">
            <div class="auth-card">
                <div class="auth-card-header">
                    <div class="portal-brand auth-brand">
                        <span class="portal-logo">A</span>
                        <div class="portal-brand-copy">
                            <p class="portal-name">AGAPE | Guardian Portal</p>
                            <span class="portal-subtitle">Create your account</span>
                        </div>
                    </div>
                    <h2>Sign Up</h2>
                    <p>Complete the form below to connect to your student's record.</p>
                </div>

                <?php if ($errors !== []): ?>
                    <div class="alert alert-error">
                        <ul class="alert-list">
                            <?php foreach ($errors as $error): ?>
                                <li><?= h($error); ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <form method="post" class="auth-form" novalidate>
                    <div class="form-grid two-column">
                        <div class="form-field">
                            <label for="first_name">Guardian First Name</label>
                            <input type="text" id="first_name" name="first_name" value="<?= h($firstName); ?>" required>
                        </div>

                        <div class="form-field">
                            <label for="last_name">Guardian Last Name</label>
                            <input type="text" id="last_name" name="last_name" value="<?= h($lastName); ?>" required>
                        </div>
                    </div>

                    <div class="form-field">
                        <label for="email">Email Address</label>
                        <input type="email" id="email" name="email" value="<?= h($email); ?>" required>
                    </div>

                    <div class="form-grid two-column">
                        <div class="form-field">
                            <label for="password">Password</label>
                            <input type="password" id="password" name="password" required>
                        </div>

                        <div class="form-field">
                            <label for="confirm_password">Confirm Password</label>
                            <input type="password" id="confirm_password" name="confirm_password" required>
                        </div>
                    </div>

                    <div class="form-field">
                        <label for="student_code">Student ID</label>
                        <input type="text" id="student_code" name="student_code" value="<?= h($studentCode); ?>" placeholder="STU-YYYY-XXXX" required>
                    </div>

                    <button type="submit" class="button button-primary button-block">Create Account</button>
                </form>

                <p class="auth-footer-text">
                    Already registered?
                    <a href="<?= h(app_url('auth/login.php')); ?>">Return to login</a>
                </p>
            </div>
        </section>
    </main>
</body>
</html>
