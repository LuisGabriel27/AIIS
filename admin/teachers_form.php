<?php

require_once __DIR__ . '/includes/auth_check.php';

$adminActivePage = 'teachers';
$adminPageTitle = 'Teacher Form';
$teacherId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$isEditMode = $teacherId > 0;
$errorMessage = null;

$teacher = [
    'first_name' => '',
    'last_name' => '',
    'email' => '',
    'phone' => '',
    'subject' => '',
    'grade_assigned' => '',
    'section' => '',
    'status' => 'active',
];

if ($isEditMode) {
    $teacherStatement = db()->prepare('SELECT * FROM teachers WHERE id = :id LIMIT 1');
    $teacherStatement->execute(['id' => $teacherId]);
    $teacherRecord = $teacherStatement->fetch();

    if ($teacherRecord === false) {
        admin_set_flash('success', 'Teacher record could not be found.');
        admin_redirect(admin_url('teachers.php'));
    }

    $teacher = $teacherRecord;
}

if (admin_is_post()) {
    $firstName = trim($_POST['first_name'] ?? '');
    $lastName = trim($_POST['last_name'] ?? '');
    $email = strtolower(trim($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $subject = trim($_POST['subject'] ?? '');
    $gradeAssigned = trim($_POST['grade_assigned'] ?? '');
    $section = trim($_POST['section'] ?? '');
    $status = trim($_POST['status'] ?? 'active');

    if ($firstName === '' || $lastName === '' || $email === '' || $subject === '' || $gradeAssigned === '' || $section === '') {
        $errorMessage = 'Please complete all required teacher fields.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errorMessage = 'Please provide a valid email address.';
    } elseif (!$isEditMode && $password === '') {
        $errorMessage = 'Password is required when adding a teacher.';
    } else {
        if ($isEditMode) {
            $statement = db()->prepare(
                'UPDATE teachers
                 SET first_name = :first_name,
                     last_name = :last_name,
                     email = :email,
                     phone = :phone,
                     subject = :subject,
                     grade_assigned = :grade_assigned,
                     section = :section,
                     status = :status' . ($password !== '' ? ', password = :password' : '') . '
                 WHERE id = :id'
            );

            $params = [
                'first_name' => $firstName,
                'last_name' => $lastName,
                'email' => $email,
                'phone' => $phone,
                'subject' => $subject,
                'grade_assigned' => $gradeAssigned,
                'section' => $section,
                'status' => $status,
                'id' => $teacherId,
            ];
            if ($password !== '') {
                $params['password'] = password_hash($password, PASSWORD_DEFAULT);
            }
            $statement->execute($params);
            admin_set_flash('success', 'Teacher record updated successfully.');
        } else {
            $statement = db()->prepare(
                'INSERT INTO teachers (first_name, last_name, email, password, phone, subject, grade_assigned, section, status)
                 VALUES (:first_name, :last_name, :email, :password, :phone, :subject, :grade_assigned, :section, :status)'
            );
            $statement->execute([
                'first_name' => $firstName,
                'last_name' => $lastName,
                'email' => $email,
                'password' => password_hash($password, PASSWORD_DEFAULT),
                'phone' => $phone,
                'subject' => $subject,
                'grade_assigned' => $gradeAssigned,
                'section' => $section,
                'status' => $status,
            ]);
            admin_set_flash('success', 'Teacher account created successfully.');
        }

        admin_redirect(admin_url('teachers.php'));
    }

    $teacher = [
        'first_name' => $firstName,
        'last_name' => $lastName,
        'email' => $email,
        'phone' => $phone,
        'subject' => $subject,
        'grade_assigned' => $gradeAssigned,
        'section' => $section,
        'status' => $status,
    ];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Teacher Form | AGAPE Admin</title>
    <link rel="stylesheet" href="<?= h(admin_url('assets/css/admin_style.css')); ?>">
</head>
<body class="admin-page">
<?php include __DIR__ . '/includes/header.php'; ?>
    <section class="admin-page-heading">
        <div>
            <h2><?= $isEditMode ? 'Edit Teacher' : 'Add Teacher'; ?></h2>
            <p>Manage teacher account details and section assignment</p>
        </div>
    </section>

    <?php if ($errorMessage !== null): ?>
        <div class="admin-alert admin-alert-error"><?= h($errorMessage); ?></div>
    <?php endif; ?>

    <form method="post" class="admin-card admin-form-layout">
        <div class="admin-form-grid admin-form-grid-two">
            <div class="admin-form-field"><label>First Name</label><input type="text" name="first_name" value="<?= h((string) $teacher['first_name']); ?>" required></div>
            <div class="admin-form-field"><label>Last Name</label><input type="text" name="last_name" value="<?= h((string) $teacher['last_name']); ?>" required></div>
            <div class="admin-form-field"><label>Email</label><input type="email" name="email" value="<?= h((string) $teacher['email']); ?>" required></div>
            <div class="admin-form-field"><label>Password <?= $isEditMode ? '(leave blank to keep current)' : ''; ?></label><input type="password" name="password" <?= $isEditMode ? '' : 'required'; ?>></div>
            <div class="admin-form-field"><label>Phone</label><input type="text" name="phone" value="<?= h((string) ($teacher['phone'] ?? '')); ?>"></div>
            <div class="admin-form-field"><label>Subject</label><input type="text" name="subject" value="<?= h((string) ($teacher['subject'] ?? '')); ?>" required></div>
            <div class="admin-form-field"><label>Grade Assigned</label><select name="grade_assigned"><?php foreach (admin_grade_options() as $gradeOption): ?><option value="<?= h($gradeOption); ?>" <?= (string) ($teacher['grade_assigned'] ?? '') === $gradeOption ? 'selected' : ''; ?>><?= h($gradeOption); ?></option><?php endforeach; ?></select></div>
            <div class="admin-form-field"><label>Section</label><input type="text" name="section" value="<?= h((string) ($teacher['section'] ?? '')); ?>" required></div>
            <div class="admin-form-field"><label>Status</label><select name="status"><option value="active" <?= (string) ($teacher['status'] ?? 'active') === 'active' ? 'selected' : ''; ?>>Active</option><option value="inactive" <?= (string) ($teacher['status'] ?? '') === 'inactive' ? 'selected' : ''; ?>>Inactive</option></select></div>
        </div>
        <div class="admin-form-actions">
            <button type="submit" class="admin-button admin-button-primary">Save</button>
            <a class="admin-button admin-button-secondary" href="<?= h(admin_url('teachers.php')); ?>">Cancel</a>
        </div>
    </form>

    <script src="<?= h(admin_url('assets/js/admin_main.js')); ?>"></script>
</main>
</div>
</div>
</body>
</html>
