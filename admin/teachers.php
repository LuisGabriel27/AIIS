<?php

require_once __DIR__ . '/includes/auth_check.php';

$adminActivePage = 'teachers';
$adminPageTitle = 'Teacher Records';
$successMessage = admin_get_flash('success');

if (admin_is_post() && isset($_POST['deactivate_teacher_id'])) {
    $deactivateStatement = db()->prepare('UPDATE teachers SET status = :status WHERE id = :id');
    $deactivateStatement->execute([
        'status' => 'inactive',
        'id' => (int) $_POST['deactivate_teacher_id'],
    ]);
    admin_set_flash('success', 'Teacher account deactivated.');
    admin_redirect(admin_url('teachers.php'));
}

$teacherStatement = db()->prepare('SELECT * FROM teachers ORDER BY last_name ASC, first_name ASC');
$teacherStatement->execute();
$teachers = $teacherStatement->fetchAll();
$teacherProfiles = [];
foreach ($teachers as $teacher) {
    $teacherProfiles[(int) $teacher['id']] = [
        'name' => trim($teacher['first_name'] . ' ' . $teacher['last_name']),
        'email' => (string) $teacher['email'],
        'phone' => (string) ($teacher['phone'] ?? ''),
        'subject' => (string) ($teacher['subject'] ?? ''),
        'grade' => (string) ($teacher['grade_assigned'] ?? ''),
        'section' => (string) ($teacher['section'] ?? ''),
        'status' => ucfirst((string) ($teacher['status'] ?? 'active')),
    ];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Teachers | AGAPE Admin</title>
    <link rel="stylesheet" href="<?= h(admin_url('assets/css/admin_style.css')); ?>">
</head>
<body class="admin-page">
<?php include __DIR__ . '/includes/header.php'; ?>
    <section class="admin-page-heading">
        <div>
            <h2>Teacher Records</h2>
            <p>Manage teacher assignments and account status</p>
        </div>
        <a class="admin-button admin-button-primary" href="<?= h(admin_url('teachers_form.php')); ?>">+ Add Teacher</a>
    </section>

    <?php if ($successMessage !== null): ?>
        <div class="admin-alert admin-alert-success"><?= h($successMessage); ?></div>
    <?php endif; ?>

    <section class="admin-card">
        <div class="admin-table-wrapper">
            <table class="admin-table admin-table-striped" id="teachers-table" data-paginated-table="15">
                <thead>
                    <tr>
                        <th>Avatar</th>
                        <th>First Name</th>
                        <th>Last Name</th>
                        <th>Email</th>
                        <th>Subject</th>
                        <th>Grade Assigned</th>
                        <th>Section</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($teachers as $teacher): ?>
                        <tr>
                            <td><span class="admin-table-avatar"><?= h(initials($teacher['first_name'], $teacher['last_name'])); ?></span></td>
                            <td><?= h((string) $teacher['first_name']); ?></td>
                            <td><?= h((string) $teacher['last_name']); ?></td>
                            <td><?= h((string) $teacher['email']); ?></td>
                            <td><?= h((string) ($teacher['subject'] ?? '')); ?></td>
                            <td><?= h((string) ($teacher['grade_assigned'] ?? '')); ?></td>
                            <td><?= h((string) ($teacher['section'] ?? '')); ?></td>
                            <td><span class="admin-status-badge <?= h((string) $teacher['status'] === 'active' ? 'is-green' : 'is-gray'); ?>"><?= h(ucfirst((string) $teacher['status'])); ?></span></td>
                            <td>
                                <div class="admin-action-links">
                                    <button type="button" class="admin-inline-button" data-open-teacher-modal="<?= h((string) $teacher['id']); ?>">View</button>
                                    <a class="admin-inline-button" href="<?= h(admin_url('teachers_form.php?id=' . (int) $teacher['id'])); ?>">Edit</a>
                                    <form method="post" class="inline-form" onsubmit="return confirm('Deactivate this teacher?');">
                                        <input type="hidden" name="deactivate_teacher_id" value="<?= h((string) $teacher['id']); ?>">
                                        <button type="submit" class="admin-inline-button is-danger">Deactivate</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="admin-pagination" data-pagination="teachers-table"></div>
    </section>

    <div class="admin-modal" id="teacher-view-modal" aria-hidden="true">
        <div class="admin-modal-card">
            <button type="button" class="admin-modal-close" data-close-modal>&times;</button>
            <h3 id="teacher-modal-name">Teacher Profile</h3>
            <dl class="admin-detail-list" id="teacher-modal-details"></dl>
        </div>
    </div>

    <script>
        window.adminPageData = {
            teachers: {
                profiles: <?= json_encode($teacherProfiles, JSON_UNESCAPED_UNICODE); ?>
            }
        };
    </script>
    <script src="<?= h(admin_url('assets/js/admin_main.js')); ?>"></script>
</main>
</div>
</div>
</body>
</html>
