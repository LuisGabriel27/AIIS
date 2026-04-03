<?php

require_once __DIR__ . '/includes/auth_check.php';

$adminActivePage = 'students';
$adminPageTitle = 'Edit Student';
$studentId = isset($_GET['id']) ? (int) $_GET['id'] : 0;

$studentStatement = db()->prepare(
    'SELECT s.*, g.id AS guardian_record_id, g.first_name AS guardian_first_name, g.last_name AS guardian_last_name, g.email AS guardian_email, g.phone AS guardian_phone, g.address AS guardian_address, g.relationship AS guardian_relationship
     FROM students s
     LEFT JOIN guardians g ON g.id = s.guardian_id
     WHERE s.id = :id
     LIMIT 1'
);
$studentStatement->execute(['id' => $studentId]);
$student = $studentStatement->fetch();

if ($student === false) {
    admin_set_flash('success', 'Student record could not be found.');
    admin_redirect(admin_url('students.php'));
}

$teacherStatement = db()->prepare('SELECT id, first_name, last_name, grade_assigned, section FROM teachers WHERE status = :status ORDER BY last_name ASC, first_name ASC');
$teacherStatement->execute(['status' => 'active']);
$teachers = $teacherStatement->fetchAll();

$errorMessage = null;

if (admin_is_post()) {
    $studentFirstName = trim($_POST['student_first_name'] ?? '');
    $studentLastName = trim($_POST['student_last_name'] ?? '');
    $studentCode = trim($_POST['student_code'] ?? '');
    $dateOfBirth = trim($_POST['date_of_birth'] ?? '');
    $gender = trim($_POST['gender'] ?? '');
    $grade = trim($_POST['grade'] ?? '');
    $section = trim($_POST['section'] ?? '');
    $academicYear = trim($_POST['academic_year'] ?? '');
    $previousSchool = trim($_POST['previous_school'] ?? '');
    $adviserTeacherId = $_POST['adviser_teacher_id'] !== '' ? (int) $_POST['adviser_teacher_id'] : null;
    $enrollmentStatus = trim($_POST['enrollment_status'] ?? 'active');
    $guardianFirstName = trim($_POST['guardian_first_name'] ?? '');
    $guardianLastName = trim($_POST['guardian_last_name'] ?? '');
    $guardianEmail = strtolower(trim($_POST['guardian_email'] ?? ''));
    $guardianPhone = trim($_POST['guardian_phone'] ?? '');
    $guardianAddress = trim($_POST['guardian_address'] ?? '');
    $guardianRelationship = trim($_POST['guardian_relationship'] ?? '');

    if ($studentFirstName === '' || $studentLastName === '' || $studentCode === '' || $grade === '' || $section === '' || $academicYear === '' || $guardianFirstName === '' || $guardianLastName === '' || $guardianEmail === '') {
        $errorMessage = 'Please complete all required fields.';
    } elseif (!filter_var($guardianEmail, FILTER_VALIDATE_EMAIL)) {
        $errorMessage = 'Please provide a valid guardian email address.';
    } else {
        try {
            $avatarUrl = $student['avatar_url'];
            if (isset($_FILES['profile_photo']) && ($_FILES['profile_photo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $avatarUrl = admin_upload_image($_FILES['profile_photo'], 'student');
            }

            $guardianUpdate = db()->prepare(
                'UPDATE guardians
                 SET first_name = :first_name,
                     last_name = :last_name,
                     email = :email,
                     phone = :phone,
                     address = :address,
                     relationship = :relationship
                 WHERE id = :id'
            );
            $guardianUpdate->execute([
                'first_name' => $guardianFirstName,
                'last_name' => $guardianLastName,
                'email' => $guardianEmail,
                'phone' => $guardianPhone,
                'address' => $guardianAddress,
                'relationship' => $guardianRelationship,
                'id' => (int) $student['guardian_record_id'],
            ]);

            $studentUpdate = db()->prepare(
                'UPDATE students
                 SET first_name = :first_name,
                     last_name = :last_name,
                     student_code = :student_code,
                     date_of_birth = :date_of_birth,
                     gender = :gender,
                     grade = :grade,
                     section = :section,
                     academic_year = :academic_year,
                     previous_school = :previous_school,
                     avatar_url = :avatar_url,
                     adviser_teacher_id = :adviser_teacher_id,
                     enrollment_status = :enrollment_status
                 WHERE id = :id'
            );
            $studentUpdate->execute([
                'first_name' => $studentFirstName,
                'last_name' => $studentLastName,
                'student_code' => $studentCode,
                'date_of_birth' => $dateOfBirth !== '' ? $dateOfBirth : null,
                'gender' => $gender !== '' ? $gender : null,
                'grade' => $grade,
                'section' => $section,
                'academic_year' => $academicYear,
                'previous_school' => $previousSchool !== '' ? $previousSchool : null,
                'avatar_url' => $avatarUrl,
                'adviser_teacher_id' => $adviserTeacherId,
                'enrollment_status' => $enrollmentStatus,
                'id' => $studentId,
            ]);

            admin_set_flash('success', 'Student record updated successfully.');
            admin_redirect(admin_url('students.php'));
        } catch (Throwable $exception) {
            $errorMessage = 'Unable to save changes right now.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Student | AGAPE Admin</title>
    <link rel="stylesheet" href="<?= h(admin_url('assets/css/admin_style.css')); ?>">
</head>
<body class="admin-page">
<?php include __DIR__ . '/includes/header.php'; ?>
    <section class="admin-page-heading">
        <div>
            <h2>Edit Student</h2>
            <p>Update student and guardian details</p>
        </div>
    </section>

    <?php if ($errorMessage !== null): ?>
        <div class="admin-alert admin-alert-error"><?= h($errorMessage); ?></div>
    <?php endif; ?>

    <form method="post" enctype="multipart/form-data" class="admin-card admin-form-layout">
        <div class="admin-form-section">
            <h3>Student Information</h3>
            <div class="admin-form-grid admin-form-grid-two">
                <div class="admin-form-field"><label>First Name</label><input type="text" name="student_first_name" value="<?= h((string) $student['first_name']); ?>" required></div>
                <div class="admin-form-field"><label>Last Name</label><input type="text" name="student_last_name" value="<?= h((string) $student['last_name']); ?>" required></div>
                <div class="admin-form-field"><label>Student ID</label><input type="text" name="student_code" value="<?= h((string) $student['student_code']); ?>" required></div>
                <div class="admin-form-field"><label>Date of Birth</label><input type="date" name="date_of_birth" value="<?= h((string) $student['date_of_birth']); ?>"></div>
                <div class="admin-form-field"><label>Gender</label><select name="gender"><option value="">Select</option><option value="Male" <?= (string) $student['gender'] === 'Male' ? 'selected' : ''; ?>>Male</option><option value="Female" <?= (string) $student['gender'] === 'Female' ? 'selected' : ''; ?>>Female</option><option value="Prefer not to say" <?= (string) $student['gender'] === 'Prefer not to say' ? 'selected' : ''; ?>>Prefer not to say</option></select></div>
                <div class="admin-form-field"><label>Grade</label><select name="grade"><?php foreach (admin_grade_options() as $gradeOption): ?><option value="<?= h($gradeOption); ?>" <?= (string) $student['grade'] === $gradeOption ? 'selected' : ''; ?>><?= h($gradeOption); ?></option><?php endforeach; ?></select></div>
                <div class="admin-form-field"><label>Section</label><input type="text" name="section" value="<?= h((string) $student['section']); ?>" required></div>
                <div class="admin-form-field"><label>Academic Year</label><input type="text" name="academic_year" value="<?= h((string) $student['academic_year']); ?>" required></div>
                <div class="admin-form-field"><label>Adviser</label><select name="adviser_teacher_id"><option value="">Unassigned</option><?php foreach ($teachers as $teacher): ?><option value="<?= h((string) $teacher['id']); ?>" <?= (int) ($student['adviser_teacher_id'] ?? 0) === (int) $teacher['id'] ? 'selected' : ''; ?>><?= h(trim($teacher['first_name'] . ' ' . $teacher['last_name'])); ?></option><?php endforeach; ?></select></div>
                <div class="admin-form-field"><label>Status</label><select name="enrollment_status"><option value="active" <?= (string) ($student['enrollment_status'] ?? 'active') === 'active' ? 'selected' : ''; ?>>Active</option><option value="probationary" <?= (string) ($student['enrollment_status'] ?? '') === 'probationary' ? 'selected' : ''; ?>>Probationary</option><option value="waitlisted" <?= (string) ($student['enrollment_status'] ?? '') === 'waitlisted' ? 'selected' : ''; ?>>Waitlisted</option><option value="inactive" <?= (string) ($student['enrollment_status'] ?? '') === 'inactive' ? 'selected' : ''; ?>>Inactive</option></select></div>
                <div class="admin-form-field admin-form-field-full"><label>Previous School</label><input type="text" name="previous_school" value="<?= h((string) ($student['previous_school'] ?? '')); ?>"></div>
                <div class="admin-form-field admin-form-field-full"><label>Profile Photo</label><input type="file" name="profile_photo" accept="image/png,image/jpeg,image/webp"></div>
            </div>
        </div>

        <div class="admin-form-section">
            <h3>Guardian Information</h3>
            <div class="admin-form-grid admin-form-grid-two">
                <div class="admin-form-field"><label>Guardian First Name</label><input type="text" name="guardian_first_name" value="<?= h((string) ($student['guardian_first_name'] ?? '')); ?>" required></div>
                <div class="admin-form-field"><label>Guardian Last Name</label><input type="text" name="guardian_last_name" value="<?= h((string) ($student['guardian_last_name'] ?? '')); ?>" required></div>
                <div class="admin-form-field"><label>Email</label><input type="email" name="guardian_email" value="<?= h((string) ($student['guardian_email'] ?? '')); ?>" required></div>
                <div class="admin-form-field"><label>Phone</label><input type="text" name="guardian_phone" value="<?= h((string) ($student['guardian_phone'] ?? '')); ?>"></div>
                <div class="admin-form-field"><label>Relationship</label><select name="guardian_relationship"><option value="Mother" <?= (string) ($student['guardian_relationship'] ?? '') === 'Mother' ? 'selected' : ''; ?>>Mother</option><option value="Father" <?= (string) ($student['guardian_relationship'] ?? '') === 'Father' ? 'selected' : ''; ?>>Father</option><option value="Guardian" <?= (string) ($student['guardian_relationship'] ?? '') === 'Guardian' ? 'selected' : ''; ?>>Guardian</option><option value="Other" <?= (string) ($student['guardian_relationship'] ?? '') === 'Other' ? 'selected' : ''; ?>>Other</option></select></div>
                <div class="admin-form-field admin-form-field-full"><label>Address</label><textarea name="guardian_address" rows="4"><?= h((string) ($student['guardian_address'] ?? '')); ?></textarea></div>
            </div>
        </div>

        <div class="admin-form-actions">
            <button type="submit" class="admin-button admin-button-primary">Save Changes</button>
            <a class="admin-button admin-button-secondary" href="<?= h(admin_url('students.php')); ?>">Cancel</a>
        </div>
    </form>

    <script src="<?= h(admin_url('assets/js/admin_main.js')); ?>"></script>
</main>
</div>
</div>
</body>
</html>
