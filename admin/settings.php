<?php

require_once __DIR__ . '/includes/auth_check.php';

$adminActivePage = 'settings';
$adminPageTitle = 'System Settings';
$errorMessage = null;
$successMessage = admin_get_flash('success');

if (admin_is_post()) {
    $action = $_POST['action'] ?? '';

    try {
        if ($action === 'save_school_profile') {
            admin_save_setting('school_name', trim($_POST['school_name'] ?? 'AGAPE Academy'));
            admin_save_setting('school_address', trim($_POST['school_address'] ?? ''));
            admin_save_setting('school_contact_email', trim($_POST['school_contact_email'] ?? ''));
            admin_save_setting('school_phone', trim($_POST['school_phone'] ?? ''));

            if (isset($_FILES['school_logo']) && ($_FILES['school_logo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $logoPath = admin_upload_image($_FILES['school_logo'], 'school_logo');
                admin_save_setting('school_logo_path', $logoPath);
            }

            admin_set_flash('success', 'School profile updated successfully.');
        } elseif ($action === 'save_academic_year') {
            admin_save_setting('current_academic_year', trim($_POST['current_academic_year'] ?? admin_academic_year_default()));
            admin_set_flash('success', 'Academic year updated successfully.');
        } elseif ($action === 'save_notifications') {
            admin_save_setting('absence_email_alerts', isset($_POST['absence_email_alerts']) ? '1' : '0');
            admin_save_setting('payment_reminders', isset($_POST['payment_reminders']) ? '1' : '0');
            admin_save_setting('sync_alerts', isset($_POST['sync_alerts']) ? '1' : '0');
            admin_set_flash('success', 'Notification settings updated successfully.');
        } elseif ($action === 'add_admin') {
            $firstName = trim($_POST['first_name'] ?? '');
            $lastName = trim($_POST['last_name'] ?? '');
            $email = strtolower(trim($_POST['email'] ?? ''));
            $password = (string) ($_POST['password'] ?? '');
            $role = trim($_POST['role'] ?? 'admin');
            $status = trim($_POST['status'] ?? 'active');

            if ($firstName === '' || $lastName === '' || $email === '' || $password === '') {
                throw new RuntimeException('Please complete all admin account fields.');
            }

            $insertStatement = db()->prepare(
                'INSERT INTO admins (first_name, last_name, email, password, role, status)
                 VALUES (:first_name, :last_name, :email, :password, :role, :status)'
            );
            $insertStatement->execute([
                'first_name' => $firstName,
                'last_name' => $lastName,
                'email' => $email,
                'password' => password_hash($password, PASSWORD_DEFAULT),
                'role' => $role,
                'status' => $status,
            ]);
            admin_set_flash('success', 'Admin account created successfully.');
        } elseif ($action === 'update_admin') {
            $targetAdminId = (int) ($_POST['admin_id'] ?? 0);
            $firstName = trim($_POST['first_name'] ?? '');
            $lastName = trim($_POST['last_name'] ?? '');
            $email = strtolower(trim($_POST['email'] ?? ''));
            $password = (string) ($_POST['password'] ?? '');
            $role = trim($_POST['role'] ?? 'admin');
            $status = trim($_POST['status'] ?? 'active');

            if ($targetAdminId <= 0 || $firstName === '' || $lastName === '' || $email === '') {
                throw new RuntimeException('Please complete all admin account fields.');
            }

            if ((int) $adminUser['id'] === $targetAdminId && $status !== 'active') {
                throw new RuntimeException('You cannot deactivate your own active session.');
            }

            $query = 'UPDATE admins
                      SET first_name = :first_name,
                          last_name = :last_name,
                          email = :email,
                          role = :role,
                          status = :status';
            $params = [
                'first_name' => $firstName,
                'last_name' => $lastName,
                'email' => $email,
                'role' => $role,
                'status' => $status,
                'id' => $targetAdminId,
            ];

            if ($password !== '') {
                $query .= ', password = :password';
                $params['password'] = password_hash($password, PASSWORD_DEFAULT);
            }

            $query .= ' WHERE id = :id';

            $updateStatement = db()->prepare($query);
            $updateStatement->execute($params);
            admin_set_flash('success', 'Admin account updated successfully.');
        } elseif ($action === 'deactivate_admin') {
            $targetAdminId = (int) ($_POST['admin_id'] ?? 0);
            if ($targetAdminId === (int) $adminUser['id']) {
                throw new RuntimeException('You cannot deactivate your own active session.');
            }

            $statement = db()->prepare('UPDATE admins SET status = :status WHERE id = :id');
            $statement->execute(['status' => 'inactive', 'id' => $targetAdminId]);
            admin_set_flash('success', 'Admin account deactivated.');
        }

        admin_redirect(admin_url('settings.php'));
    } catch (Throwable $exception) {
        $errorMessage = $exception->getMessage();
    }
}

$settings = admin_settings();
$adminAccountsStmt = db()->prepare('SELECT * FROM admins ORDER BY created_at DESC');
$adminAccountsStmt->execute();
$adminAccounts = $adminAccountsStmt->fetchAll();
$adminAccountsPayload = [];
foreach ($adminAccounts as $account) {
    $adminAccountsPayload[(int) $account['id']] = [
        'id' => (int) $account['id'],
        'firstName' => (string) $account['first_name'],
        'lastName' => (string) $account['last_name'],
        'email' => (string) $account['email'],
        'role' => (string) $account['role'],
        'status' => (string) $account['status'],
    ];
}
$logoPath = admin_setting('school_logo_path', '');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Settings | AGAPE Admin</title>
    <link rel="stylesheet" href="<?= h(admin_url('assets/css/admin_style.css')); ?>">
</head>
<body class="admin-page">
<?php include __DIR__ . '/includes/header.php'; ?>
    <section class="admin-page-heading">
        <div>
            <h2>System Settings</h2>
            <p>Manage school profile, academic year, admin access, and notifications</p>
        </div>
    </section>

    <?php if ($successMessage !== null): ?>
        <div class="admin-alert admin-alert-success"><?= h($successMessage); ?></div>
    <?php endif; ?>
    <?php if ($errorMessage !== null): ?>
        <div class="admin-alert admin-alert-error"><?= h($errorMessage); ?></div>
    <?php endif; ?>

    <div class="admin-settings-grid">
        <form method="post" enctype="multipart/form-data" class="admin-card admin-form-section">
            <input type="hidden" name="action" value="save_school_profile">
            <h3>School Profile</h3>
            <?php if ($logoPath !== ''): ?><img class="admin-settings-logo" src="<?= h(app_url($logoPath)); ?>" alt="School Logo"><?php endif; ?>
            <div class="admin-form-grid">
                <div class="admin-form-field"><label>School Name</label><input type="text" name="school_name" value="<?= h(admin_setting('school_name', 'AGAPE Academy')); ?>"></div>
                <div class="admin-form-field"><label>Logo Upload</label><input type="file" name="school_logo" accept="image/png,image/jpeg,image/webp"></div>
                <div class="admin-form-field"><label>Address</label><textarea name="school_address" rows="3"><?= h(admin_setting('school_address', '')); ?></textarea></div>
                <div class="admin-form-field"><label>Contact Email</label><input type="email" name="school_contact_email" value="<?= h(admin_setting('school_contact_email', '')); ?>"></div>
                <div class="admin-form-field"><label>Phone</label><input type="text" name="school_phone" value="<?= h(admin_setting('school_phone', '')); ?>"></div>
                <button type="submit" class="admin-button admin-button-primary">Save School Profile</button>
            </div>
        </form>

        <form method="post" class="admin-card admin-form-section">
            <input type="hidden" name="action" value="save_academic_year">
            <h3>Academic Year</h3>
            <div class="admin-form-grid">
                <div class="admin-form-field"><label>Current Academic Year</label><input type="text" name="current_academic_year" value="<?= h(admin_current_academic_year()); ?>"></div>
                <button type="submit" class="admin-button admin-button-primary">Save Academic Year</button>
            </div>
        </form>

        <section class="admin-card admin-form-section">
            <div class="admin-card-header"><h3>Admin Accounts</h3><button type="button" class="admin-button admin-button-primary" data-open-admin-modal>Add Admin</button></div>
            <div class="admin-table-wrapper">
                <table class="admin-table">
                    <thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Status</th><th>Action</th></tr></thead>
                    <tbody>
                        <?php foreach ($adminAccounts as $account): ?>
                            <tr>
                                <td><?= h(admin_full_name($account)); ?></td>
                                <td><?= h((string) $account['email']); ?></td>
                                <td><?= h((string) $account['role']); ?></td>
                                <td><span class="admin-status-badge <?= h((string) $account['status'] === 'active' ? 'is-green' : 'is-gray'); ?>"><?= h(ucfirst((string) $account['status'])); ?></span></td>
                                <td>
                                    <div class="admin-action-links">
                                        <button type="button" class="admin-inline-button" data-open-admin-edit="<?= h((string) $account['id']); ?>">Edit</button>
                                        <?php if ((int) $account['id'] !== (int) $adminUser['id']): ?>
                                            <form method="post" class="inline-form">
                                                <input type="hidden" name="action" value="deactivate_admin">
                                                <input type="hidden" name="admin_id" value="<?= h((string) $account['id']); ?>">
                                                <button type="submit" class="admin-inline-button is-danger">Deactivate</button>
                                            </form>
                                        <?php else: ?>
                                            <span class="admin-inline-button is-muted">Current User</span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <form method="post" class="admin-card admin-form-section">
            <input type="hidden" name="action" value="save_notifications">
            <h3>Notification Settings</h3>
            <label class="admin-toggle"><input type="checkbox" name="absence_email_alerts" <?= admin_setting('absence_email_alerts', '0') === '1' ? 'checked' : ''; ?>><span>Email alerts for absences</span></label>
            <label class="admin-toggle"><input type="checkbox" name="payment_reminders" <?= admin_setting('payment_reminders', '0') === '1' ? 'checked' : ''; ?>><span>Payment reminders</span></label>
            <label class="admin-toggle"><input type="checkbox" name="sync_alerts" <?= admin_setting('sync_alerts', '0') === '1' ? 'checked' : ''; ?>><span>Sync alerts</span></label>
            <button type="submit" class="admin-button admin-button-primary">Save Notifications</button>
        </form>
    </div>

    <div class="admin-modal" id="admin-account-modal" aria-hidden="true">
        <div class="admin-modal-card">
            <button type="button" class="admin-modal-close" data-close-modal>&times;</button>
            <h3 id="admin-account-modal-title">Add Admin Account</h3>
            <form method="post" class="admin-form-grid" id="admin-account-form">
                <input type="hidden" name="action" value="add_admin" id="admin-account-action">
                <input type="hidden" name="admin_id" value="" id="admin-account-id">
                <div class="admin-form-field"><label>First Name</label><input type="text" name="first_name" id="admin-account-first-name" required></div>
                <div class="admin-form-field"><label>Last Name</label><input type="text" name="last_name" id="admin-account-last-name" required></div>
                <div class="admin-form-field"><label>Email</label><input type="email" name="email" id="admin-account-email" required></div>
                <div class="admin-form-field"><label id="admin-account-password-label">Password</label><input type="password" name="password" id="admin-account-password" required></div>
                <div class="admin-form-field"><label>Role</label><select name="role" id="admin-account-role"><option value="admin">Admin</option><option value="superadmin">Superadmin</option></select></div>
                <div class="admin-form-field"><label>Status</label><select name="status" id="admin-account-status"><option value="active">Active</option><option value="inactive">Inactive</option></select></div>
                <button type="submit" class="admin-button admin-button-primary" id="admin-account-submit">Add Admin</button>
            </form>
        </div>
    </div>

    <script>
        window.adminPageData = {
            settings: {
                adminAccounts: <?= json_encode($adminAccountsPayload, JSON_UNESCAPED_UNICODE); ?>,
                currentAdminId: <?= json_encode((int) $adminUser['id']); ?>
            }
        };
    </script>
    <script src="<?= h(admin_url('assets/js/admin_main.js')); ?>"></script>
</main>
</div>
</div>
</body>
</html>
