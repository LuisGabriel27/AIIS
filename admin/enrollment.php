<?php

require_once __DIR__ . '/includes/auth_check.php';

$adminActivePage = 'enrollment';
$adminPageTitle = 'Enrollment';
$errorMessage = null;
$teacherStatement = db()->prepare('SELECT id, first_name, last_name FROM teachers WHERE status = :status ORDER BY last_name ASC, first_name ASC');
$teacherStatement->execute(['status' => 'active']);
$teachers = $teacherStatement->fetchAll();

$currentYear = (int) date('Y');
$academicYearOptions = [];
for ($offset = 0; $offset < 3; $offset++) {
    $startYear = $currentYear + $offset;
    $academicYearOptions[] = $startYear . '-' . ($startYear + 1);
}

$formData = [
    'student_first_name' => '',
    'student_last_name' => '',
    'date_of_birth' => '',
    'gender' => '',
    'grade' => '',
    'section' => '',
    'academic_year' => $academicYearOptions[0],
    'student_code' => 'STU-' . date('Y') . '-' . random_int(1000, 9999),
    'previous_school' => '',
    'adviser_teacher_id' => '',
    'enrollment_status' => 'active',
    'guardian_first_name' => '',
    'guardian_last_name' => '',
    'relationship' => '',
    'guardian_email' => '',
    'guardian_phone' => '',
    'guardian_address' => '',
    'total_annual_fee' => '',
    'payment_plan' => '',
    'down_payment' => '',
    'payment_method' => '',
];

if (admin_is_post()) {
    foreach (array_keys($formData) as $field) {
        $formData[$field] = trim((string) ($_POST[$field] ?? ''));
    }

    $totalAnnualFee = is_numeric($formData['total_annual_fee']) ? (float) $formData['total_annual_fee'] : -1;
    $downPayment = is_numeric($formData['down_payment']) ? (float) $formData['down_payment'] : -1;

    if ($formData['student_first_name'] === '' || $formData['student_last_name'] === '' || $formData['grade'] === '' || $formData['section'] === '' || $formData['academic_year'] === '' || $formData['student_code'] === '' || $formData['guardian_first_name'] === '' || $formData['guardian_last_name'] === '' || $formData['guardian_email'] === '' || $formData['total_annual_fee'] === '' || $formData['payment_plan'] === '' || $formData['down_payment'] === '' || $formData['payment_method'] === '') {
        $errorMessage = 'Please complete all required fields.';
    } elseif (!filter_var($formData['guardian_email'], FILTER_VALIDATE_EMAIL)) {
        $errorMessage = 'Please provide a valid guardian email address.';
    } elseif ($totalAnnualFee <= 0 || $downPayment < 0 || $downPayment > $totalAnnualFee) {
        $errorMessage = 'Please review the financial values before saving enrollment.';
    } else {
        try {
            db()->beginTransaction();

            $guardianStatement = db()->prepare('SELECT id FROM guardians WHERE email = :email LIMIT 1');
            $guardianStatement->execute(['email' => strtolower($formData['guardian_email'])]);
            $existingGuardian = $guardianStatement->fetch();

            if ($existingGuardian !== false) {
                $guardianId = (int) $existingGuardian['id'];
                $guardianUpdate = db()->prepare(
                    'UPDATE guardians
                     SET first_name = :first_name,
                         last_name = :last_name,
                         phone = :phone,
                         address = :address,
                         relationship = :relationship
                     WHERE id = :id'
                );
                $guardianUpdate->execute([
                    'first_name' => $formData['guardian_first_name'],
                    'last_name' => $formData['guardian_last_name'],
                    'phone' => $formData['guardian_phone'],
                    'address' => $formData['guardian_address'],
                    'relationship' => $formData['relationship'],
                    'id' => $guardianId,
                ]);
            } else {
                $guardianInsert = db()->prepare(
                    'INSERT INTO guardians (first_name, last_name, email, password, phone, address, relationship)
                     VALUES (:first_name, :last_name, :email, :password, :phone, :address, :relationship)'
                );
                $guardianInsert->execute([
                    'first_name' => $formData['guardian_first_name'],
                    'last_name' => $formData['guardian_last_name'],
                    'email' => strtolower($formData['guardian_email']),
                    'password' => 'PENDING::' . password_hash(bin2hex(random_bytes(8)), PASSWORD_DEFAULT),
                    'phone' => $formData['guardian_phone'],
                    'address' => $formData['guardian_address'],
                    'relationship' => $formData['relationship'],
                ]);
                $guardianId = (int) db()->lastInsertId();
            }

            $avatarUrl = null;
            if (isset($_FILES['profile_photo']) && ($_FILES['profile_photo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $avatarUrl = admin_upload_image($_FILES['profile_photo'], 'student');
            }

            $studentInsert = db()->prepare(
                'INSERT INTO students (guardian_id, first_name, last_name, student_code, date_of_birth, gender, grade, section, academic_year, previous_school, avatar_url, adviser_teacher_id, enrollment_status)
                 VALUES (:guardian_id, :first_name, :last_name, :student_code, :date_of_birth, :gender, :grade, :section, :academic_year, :previous_school, :avatar_url, :adviser_teacher_id, :enrollment_status)'
            );
            $studentInsert->execute([
                'guardian_id' => $guardianId,
                'first_name' => $formData['student_first_name'],
                'last_name' => $formData['student_last_name'],
                'student_code' => $formData['student_code'],
                'date_of_birth' => $formData['date_of_birth'] !== '' ? $formData['date_of_birth'] : null,
                'gender' => $formData['gender'] !== '' ? $formData['gender'] : null,
                'grade' => $formData['grade'],
                'section' => $formData['section'],
                'academic_year' => $formData['academic_year'],
                'previous_school' => $formData['previous_school'] !== '' ? $formData['previous_school'] : null,
                'avatar_url' => $avatarUrl,
                'adviser_teacher_id' => $formData['adviser_teacher_id'] !== '' ? (int) $formData['adviser_teacher_id'] : null,
                'enrollment_status' => $formData['enrollment_status'],
            ]);
            $studentId = (int) db()->lastInsertId();

            $feeInsert = db()->prepare(
                'INSERT INTO enrollment_fees (student_id, total_annual_fee, payment_plan, down_payment, preferred_payment_method)
                 VALUES (:student_id, :total_annual_fee, :payment_plan, :down_payment, :preferred_payment_method)'
            );
            $feeInsert->execute([
                'student_id' => $studentId,
                'total_annual_fee' => $totalAnnualFee,
                'payment_plan' => $formData['payment_plan'],
                'down_payment' => $downPayment,
                'preferred_payment_method' => $formData['payment_method'],
            ]);

            $paymentInsert = db()->prepare(
                'INSERT INTO payments (student_id, installment_label, amount, due_date, payment_date, status, payment_method, transaction_id, receipt_number)
                 VALUES (:student_id, :installment_label, :amount, :due_date, :payment_date, :status, :payment_method, :transaction_id, :receipt_number)'
            );
            foreach (build_payment_schedule($totalAnnualFee, $formData['payment_plan'], $downPayment, $formData['payment_method']) as $paymentRow) {
                $paymentInsert->execute([
                    'student_id' => $studentId,
                    'installment_label' => $paymentRow['installment_label'],
                    'amount' => $paymentRow['amount'],
                    'due_date' => $paymentRow['due_date'],
                    'payment_date' => $paymentRow['payment_date'],
                    'status' => $paymentRow['status'],
                    'payment_method' => $paymentRow['payment_method'],
                    'transaction_id' => $paymentRow['transaction_id'],
                    'receipt_number' => $paymentRow['receipt_number'],
                ]);
            }

            db()->commit();
            admin_set_flash('success', 'Student enrolled successfully.');
            admin_redirect(admin_url('students_edit.php?id=' . $studentId));
        } catch (Throwable $exception) {
            if (db()->inTransaction()) {
                db()->rollBack();
            }
            $errorMessage = 'Unable to save enrollment right now.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Enrollment | AGAPE Admin</title>
    <link rel="stylesheet" href="<?= h(admin_url('assets/css/admin_style.css')); ?>">
</head>
<body class="admin-page">
<?php include __DIR__ . '/includes/header.php'; ?>
    <section class="admin-page-heading">
        <div>
            <h2>Enrollment Processing</h2>
            <p>Capture student, guardian, teacher, and financial data in a single admin workflow</p>
        </div>
    </section>

    <?php if ($errorMessage !== null): ?>
        <div class="admin-alert admin-alert-error"><?= h($errorMessage); ?></div>
    <?php endif; ?>

    <form method="post" enctype="multipart/form-data" class="admin-enrollment-grid">
        <section class="admin-card admin-form-section"><h3>Student Personal Information</h3><div class="admin-form-grid admin-form-grid-two"><div class="admin-form-field"><label>First Name</label><input type="text" name="student_first_name" value="<?= h($formData['student_first_name']); ?>" required></div><div class="admin-form-field"><label>Last Name</label><input type="text" name="student_last_name" value="<?= h($formData['student_last_name']); ?>" required></div><div class="admin-form-field"><label>Date of Birth</label><input type="date" name="date_of_birth" value="<?= h($formData['date_of_birth']); ?>"></div><div class="admin-form-field"><label>Gender</label><select name="gender"><option value="">Select</option><option value="Male" <?= $formData['gender'] === 'Male' ? 'selected' : ''; ?>>Male</option><option value="Female" <?= $formData['gender'] === 'Female' ? 'selected' : ''; ?>>Female</option><option value="Prefer not to say" <?= $formData['gender'] === 'Prefer not to say' ? 'selected' : ''; ?>>Prefer not to say</option></select></div><div class="admin-form-field admin-form-field-full"><label>Profile Photo Upload</label><input type="file" name="profile_photo" accept="image/png,image/jpeg,image/webp"></div></div></section>
        <section class="admin-card admin-form-section"><h3>Academic Information</h3><div class="admin-form-grid admin-form-grid-two"><div class="admin-form-field"><label>Grade Level</label><select name="grade"><?php foreach (admin_grade_options() as $gradeOption): ?><option value="<?= h($gradeOption); ?>" <?= $formData['grade'] === $gradeOption ? 'selected' : ''; ?>><?= h($gradeOption); ?></option><?php endforeach; ?></select></div><div class="admin-form-field"><label>Section</label><input type="text" name="section" value="<?= h($formData['section']); ?>" required></div><div class="admin-form-field"><label>Academic Year</label><select name="academic_year"><?php foreach ($academicYearOptions as $yearOption): ?><option value="<?= h($yearOption); ?>" <?= $formData['academic_year'] === $yearOption ? 'selected' : ''; ?>><?= h($yearOption); ?></option><?php endforeach; ?></select></div><div class="admin-form-field"><label>Student ID</label><input type="text" name="student_code" value="<?= h($formData['student_code']); ?>" data-student-id-input required></div><div class="admin-form-field"><label>Previous School</label><input type="text" name="previous_school" value="<?= h($formData['previous_school']); ?>"></div><div class="admin-form-field"><label>Teacher / Adviser</label><select name="adviser_teacher_id"><option value="">Unassigned</option><?php foreach ($teachers as $teacher): ?><option value="<?= h((string) $teacher['id']); ?>" <?= $formData['adviser_teacher_id'] === (string) $teacher['id'] ? 'selected' : ''; ?>><?= h(trim($teacher['first_name'] . ' ' . $teacher['last_name'])); ?></option><?php endforeach; ?></select></div><div class="admin-form-field"><label>Enrollment Status</label><select name="enrollment_status"><option value="active" <?= $formData['enrollment_status'] === 'active' ? 'selected' : ''; ?>>Active</option><option value="probationary" <?= $formData['enrollment_status'] === 'probationary' ? 'selected' : ''; ?>>Probationary</option><option value="waitlisted" <?= $formData['enrollment_status'] === 'waitlisted' ? 'selected' : ''; ?>>Waitlisted</option></select></div></div></section>
        <section class="admin-card admin-form-section"><h3>Guardian / Contact Information</h3><div class="admin-form-grid admin-form-grid-two"><div class="admin-form-field"><label>Guardian First Name</label><input type="text" name="guardian_first_name" value="<?= h($formData['guardian_first_name']); ?>" required></div><div class="admin-form-field"><label>Guardian Last Name</label><input type="text" name="guardian_last_name" value="<?= h($formData['guardian_last_name']); ?>" required></div><div class="admin-form-field"><label>Relationship</label><select name="relationship"><option value="Mother" <?= $formData['relationship'] === 'Mother' ? 'selected' : ''; ?>>Mother</option><option value="Father" <?= $formData['relationship'] === 'Father' ? 'selected' : ''; ?>>Father</option><option value="Guardian" <?= $formData['relationship'] === 'Guardian' ? 'selected' : ''; ?>>Guardian</option><option value="Other" <?= $formData['relationship'] === 'Other' ? 'selected' : ''; ?>>Other</option></select></div><div class="admin-form-field"><label>Email Address</label><input type="email" name="guardian_email" value="<?= h($formData['guardian_email']); ?>" required></div><div class="admin-form-field"><label>Phone Number</label><input type="text" name="guardian_phone" value="<?= h($formData['guardian_phone']); ?>"></div><div class="admin-form-field admin-form-field-full"><label>Home Address</label><textarea name="guardian_address" rows="4"><?= h($formData['guardian_address']); ?></textarea></div></div></section>
        <section class="admin-card admin-form-section"><h3>Financial Setup</h3><div class="admin-form-grid admin-form-grid-two"><div class="admin-form-field"><label>Total Annual Fee</label><input type="number" step="0.01" name="total_annual_fee" value="<?= h($formData['total_annual_fee']); ?>" required></div><div class="admin-form-field"><label>Payment Plan</label><select name="payment_plan"><option value="full" <?= $formData['payment_plan'] === 'full' ? 'selected' : ''; ?>>Full Payment</option><option value="2_installments" <?= $formData['payment_plan'] === '2_installments' ? 'selected' : ''; ?>>2 Installments</option><option value="6_installments" <?= $formData['payment_plan'] === '6_installments' ? 'selected' : ''; ?>>6 Installments</option><option value="12_installments" <?= $formData['payment_plan'] === '12_installments' ? 'selected' : ''; ?>>12 Installments</option></select></div><div class="admin-form-field"><label>Down Payment Amount</label><input type="number" step="0.01" name="down_payment" value="<?= h($formData['down_payment']); ?>" required></div><div class="admin-form-field"><label>Payment Method</label><select name="payment_method"><option value="Cash" <?= $formData['payment_method'] === 'Cash' ? 'selected' : ''; ?>>Cash</option><option value="Bank Transfer" <?= $formData['payment_method'] === 'Bank Transfer' ? 'selected' : ''; ?>>Bank Transfer</option><option value="GCash" <?= $formData['payment_method'] === 'GCash' ? 'selected' : ''; ?>>GCash</option><option value="Maya" <?= $formData['payment_method'] === 'Maya' ? 'selected' : ''; ?>>Maya</option></select></div></div></section>
        <div class="admin-form-actions admin-form-actions-full"><button type="submit" class="admin-button admin-button-primary">Save &amp; Enroll</button></div>
    </form>

    <script src="<?= h(admin_url('assets/js/admin_main.js')); ?>"></script>
</main>
</div>
</div>
</body>
</html>
