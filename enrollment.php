<?php
declare(strict_types=1);

require_once __DIR__ . '/db/config.php';

$guardian = require_auth();
$errors = [];
$successMessage = null;
$redirectTarget = app_url('dashboard.php');
$generatedStudentCode = 'STU-' . date('Y') . '-' . random_int(1000, 9999);
$currentYear = (int) date('Y');
$academicYearOptions = [];

for ($offset = 0; $offset < 3; $offset++) {
    $startYear = $currentYear + $offset;
    $academicYearOptions[] = $startYear . '–' . ($startYear + 1);
}

$formData = [
    'student_first_name' => '',
    'student_last_name' => '',
    'date_of_birth' => '',
    'gender' => '',
    'grade' => '',
    'section' => '',
    'academic_year' => $academicYearOptions[0],
    'student_code' => $generatedStudentCode,
    'previous_school' => '',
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

if (is_post_request()) {
    foreach (array_keys($formData) as $field) {
        $formData[$field] = trim((string) ($_POST[$field] ?? ''));
    }

    $allowedGrades = array_map(static fn (int $grade): string => 'Grade ' . $grade, range(1, 12));
    $allowedGenders = ['Male', 'Female', 'Prefer not to say'];
    $allowedRelationships = ['Mother', 'Father', 'Guardian', 'Other'];
    $allowedPlans = ['full', '2_installments', '6_installments', '12_installments'];
    $allowedMethods = ['Cash', 'Bank Transfer', 'GCash', 'Maya'];

    if (
        $formData['student_first_name'] === ''
        || $formData['student_last_name'] === ''
        || $formData['date_of_birth'] === ''
        || $formData['grade'] === ''
        || $formData['section'] === ''
        || $formData['academic_year'] === ''
        || $formData['student_code'] === ''
        || $formData['guardian_first_name'] === ''
        || $formData['guardian_last_name'] === ''
        || $formData['relationship'] === ''
        || $formData['guardian_email'] === ''
        || $formData['guardian_phone'] === ''
        || $formData['guardian_address'] === ''
        || $formData['total_annual_fee'] === ''
        || $formData['payment_plan'] === ''
        || $formData['down_payment'] === ''
        || $formData['payment_method'] === ''
    ) {
        $errors[] = 'Please complete all required enrollment fields.';
    }

    if (!filter_var($formData['guardian_email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please provide a valid guardian email address.';
    }

    if (!in_array($formData['grade'], $allowedGrades, true)) {
        $errors[] = 'Please select a valid grade level.';
    }

    if ($formData['gender'] !== '' && !in_array($formData['gender'], $allowedGenders, true)) {
        $errors[] = 'Please select a valid gender option.';
    }

    if (!in_array($formData['relationship'], $allowedRelationships, true)) {
        $errors[] = 'Please select a valid relationship.';
    }

    if (!in_array($formData['academic_year'], $academicYearOptions, true)) {
        $errors[] = 'Please select a valid academic year.';
    }

    if (!preg_match('/^STU-\d{4}-\d{4}$/', $formData['student_code'])) {
        $errors[] = 'Student ID must follow the format STU-YYYY-XXXX.';
    }

    if (!in_array($formData['payment_plan'], $allowedPlans, true)) {
        $errors[] = 'Please select a valid payment plan.';
    }

    if (!in_array($formData['payment_method'], $allowedMethods, true)) {
        $errors[] = 'Please select a valid payment method.';
    }

    $totalAnnualFee = is_numeric($formData['total_annual_fee']) ? (float) $formData['total_annual_fee'] : -1;
    $downPayment = is_numeric($formData['down_payment']) ? (float) $formData['down_payment'] : -1;

    if ($totalAnnualFee <= 0) {
        $errors[] = 'Total annual fee must be greater than zero.';
    }

    if ($downPayment < 0) {
        $errors[] = 'Down payment must be zero or greater.';
    }

    if ($downPayment > $totalAnnualFee) {
        $errors[] = 'Down payment cannot be greater than the total annual fee.';
    }

    if ($formData['payment_plan'] === 'full' && abs($downPayment - $totalAnnualFee) > 0.01) {
        $errors[] = 'For full payment, the down payment amount must match the total annual fee.';
    }

    if ($formData['payment_plan'] !== 'full' && $downPayment >= $totalAnnualFee) {
        $errors[] = 'For installment plans, the down payment must be less than the total annual fee.';
    }

    $studentCodeStatement = db()->prepare('SELECT id FROM students WHERE student_code = :student_code LIMIT 1');
    $studentCodeStatement->execute(['student_code' => $formData['student_code']]);

    if ($studentCodeStatement->fetch() !== false) {
        $errors[] = 'The generated Student ID is already in use. Please refresh the page or edit the Student ID.';
    }

    $uploadedPhoto = $_FILES['profile_photo'] ?? null;
    $avatarUrl = null;
    $savedAvatarPath = null;

    if ($uploadedPhoto !== null && ($uploadedPhoto['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        if (($uploadedPhoto['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
            $errors[] = 'There was a problem uploading the profile photo.';
        } elseif (($uploadedPhoto['size'] ?? 0) > 5 * 1024 * 1024) {
            $errors[] = 'Profile photo must be 5MB or smaller.';
        } else {
            $mimeType = mime_content_type((string) $uploadedPhoto['tmp_name']);
            $allowedMimes = [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp',
            ];

            if (!isset($allowedMimes[$mimeType])) {
                $errors[] = 'Profile photo must be a JPG, PNG, or WEBP image.';
            }
        }
    }

    if ($errors === []) {
        try {
            db()->beginTransaction();

            $guardianStatement = db()->prepare('SELECT id FROM guardians WHERE email = :email LIMIT 1');
            $guardianStatement->execute(['email' => strtolower($formData['guardian_email'])]);
            $existingGuardian = $guardianStatement->fetch();

            if ($existingGuardian !== false) {
                $guardianId = (int) $existingGuardian['id'];

                $updateGuardian = db()->prepare(
                    'UPDATE guardians
                     SET first_name = :first_name,
                         last_name = :last_name,
                         phone = :phone,
                         address = :address,
                         relationship = :relationship
                     WHERE id = :id'
                );
                $updateGuardian->execute([
                    'first_name' => $formData['guardian_first_name'],
                    'last_name' => $formData['guardian_last_name'],
                    'phone' => $formData['guardian_phone'],
                    'address' => $formData['guardian_address'],
                    'relationship' => $formData['relationship'],
                    'id' => $guardianId,
                ]);
            } else {
                $placeholderPassword = 'PENDING::' . password_hash(bin2hex(random_bytes(8)), PASSWORD_DEFAULT);

                $insertGuardian = db()->prepare(
                    'INSERT INTO guardians (first_name, last_name, email, password, phone, address, relationship)
                     VALUES (:first_name, :last_name, :email, :password, :phone, :address, :relationship)'
                );
                $insertGuardian->execute([
                    'first_name' => $formData['guardian_first_name'],
                    'last_name' => $formData['guardian_last_name'],
                    'email' => strtolower($formData['guardian_email']),
                    'password' => $placeholderPassword,
                    'phone' => $formData['guardian_phone'],
                    'address' => $formData['guardian_address'],
                    'relationship' => $formData['relationship'],
                ]);

                $guardianId = (int) db()->lastInsertId();
            }

            if ($uploadedPhoto !== null && ($uploadedPhoto['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $mimeType = mime_content_type((string) $uploadedPhoto['tmp_name']);
                $allowedMimes = [
                    'image/jpeg' => 'jpg',
                    'image/png' => 'png',
                    'image/webp' => 'webp',
                ];
                $extension = $allowedMimes[$mimeType];
                $uploadDirectory = project_path('assets/uploads');

                if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0775, true) && !is_dir($uploadDirectory)) {
                    throw new RuntimeException('Upload directory could not be created.');
                }

                $safeFilename = 'student_' . strtolower(preg_replace('/[^a-zA-Z0-9]+/', '_', $formData['student_code'])) . '_' . bin2hex(random_bytes(4)) . '.' . $extension;
                $savedAvatarPath = $uploadDirectory . DIRECTORY_SEPARATOR . $safeFilename;

                if (!move_uploaded_file((string) $uploadedPhoto['tmp_name'], $savedAvatarPath)) {
                    throw new RuntimeException('Profile photo could not be saved.');
                }

                $avatarUrl = 'assets/uploads/' . $safeFilename;
            }

            $insertStudent = db()->prepare(
                'INSERT INTO students (
                    guardian_id,
                    first_name,
                    last_name,
                    student_code,
                    date_of_birth,
                    gender,
                    grade,
                    section,
                    academic_year,
                    previous_school,
                    avatar_url
                 )
                 VALUES (
                    :guardian_id,
                    :first_name,
                    :last_name,
                    :student_code,
                    :date_of_birth,
                    :gender,
                    :grade,
                    :section,
                    :academic_year,
                    :previous_school,
                    :avatar_url
                 )'
            );
            $insertStudent->execute([
                'guardian_id' => $guardianId,
                'first_name' => $formData['student_first_name'],
                'last_name' => $formData['student_last_name'],
                'student_code' => $formData['student_code'],
                'date_of_birth' => $formData['date_of_birth'],
                'gender' => $formData['gender'],
                'grade' => $formData['grade'],
                'section' => $formData['section'],
                'academic_year' => $formData['academic_year'],
                'previous_school' => $formData['previous_school'] !== '' ? $formData['previous_school'] : null,
                'avatar_url' => $avatarUrl,
            ]);

            $studentId = (int) db()->lastInsertId();

            $insertFee = db()->prepare(
                'INSERT INTO enrollment_fees (student_id, total_annual_fee, payment_plan, down_payment, preferred_payment_method)
                 VALUES (:student_id, :total_annual_fee, :payment_plan, :down_payment, :preferred_payment_method)'
            );
            $insertFee->execute([
                'student_id' => $studentId,
                'total_annual_fee' => $totalAnnualFee,
                'payment_plan' => $formData['payment_plan'],
                'down_payment' => $downPayment,
                'preferred_payment_method' => $formData['payment_method'],
            ]);

            $scheduleRows = build_payment_schedule($totalAnnualFee, $formData['payment_plan'], $downPayment, $formData['payment_method']);
            $paymentInsert = db()->prepare(
                'INSERT INTO payments (
                    student_id,
                    installment_label,
                    amount,
                    due_date,
                    payment_date,
                    status,
                    payment_method,
                    transaction_id,
                    receipt_number
                 )
                 VALUES (
                    :student_id,
                    :installment_label,
                    :amount,
                    :due_date,
                    :payment_date,
                    :status,
                    :payment_method,
                    :transaction_id,
                    :receipt_number
                 )'
            );

            foreach ($scheduleRows as $row) {
                $paymentInsert->execute([
                    'student_id' => $studentId,
                    'installment_label' => $row['installment_label'],
                    'amount' => $row['amount'],
                    'due_date' => $row['due_date'],
                    'payment_date' => $row['payment_date'],
                    'status' => $row['status'],
                    'payment_method' => $row['payment_method'],
                    'transaction_id' => $row['transaction_id'],
                    'receipt_number' => $row['receipt_number'],
                ]);
            }

            db()->commit();

            $successMessage = 'Student ' . $formData['student_first_name'] . ' ' . $formData['student_last_name'] . ' has been successfully enrolled. Student ID: ' . $formData['student_code'];
            $formData['student_code'] = 'STU-' . date('Y') . '-' . random_int(1000, 9999);
        } catch (Throwable $exception) {
            if (db()->inTransaction()) {
                db()->rollBack();
            }

            if ($savedAvatarPath !== null && file_exists($savedAvatarPath)) {
                unlink($savedAvatarPath);
            }

            $errors[] = 'Unable to save enrollment right now. Please review the form and try again.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Enrollment | AGAPE Guardian Portal</title>
    <link rel="stylesheet" href="<?= h(app_url('assets/css/style.css')); ?>">
    <?php if ($successMessage !== null): ?>
        <meta http-equiv="refresh" content="3;url=<?= h($redirectTarget); ?>">
    <?php endif; ?>
</head>
<body class="app-page">
    <div class="portal-shell">
        <?php include __DIR__ . '/includes/header.php'; ?>

        <main class="portal-content">
            <section class="page-header-card">
                <div class="breadcrumb">Dashboard &gt; Enrollment</div>
                <h1>Student Enrollment</h1>
                <p>Enroll a new student into the system</p>
            </section>

            <?php if ($successMessage !== null): ?>
                <div class="alert alert-success enrollment-alert">
                    <?= h($successMessage); ?>
                    <span>Redirecting to dashboard in 3 seconds...</span>
                </div>
            <?php endif; ?>

            <?php if ($errors !== []): ?>
                <div class="alert alert-error enrollment-alert">
                    <ul class="alert-list">
                        <?php foreach ($errors as $error): ?>
                            <li><?= h($error); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form id="enrollment-form" class="enrollment-form" method="post" enctype="multipart/form-data" novalidate>
                <section class="step-card">
                    <div class="step-card-header">
                        <span class="step-number">1</span>
                        <div>
                            <h2>Student Personal Information</h2>
                            <p>Capture the student's personal identity and profile photo.</p>
                        </div>
                    </div>

                    <div class="form-grid enrollment-grid">
                        <div class="form-field">
                            <label for="student_first_name">First Name</label>
                            <input type="text" id="student_first_name" name="student_first_name" value="<?= h($formData['student_first_name']); ?>" required>
                        </div>

                        <div class="form-field">
                            <label for="student_last_name">Last Name</label>
                            <input type="text" id="student_last_name" name="student_last_name" value="<?= h($formData['student_last_name']); ?>" required>
                        </div>

                        <div class="form-field">
                            <label for="date_of_birth">Date of Birth</label>
                            <input type="date" id="date_of_birth" name="date_of_birth" value="<?= h($formData['date_of_birth']); ?>" required>
                        </div>

                        <div class="form-field">
                            <label for="gender">Gender</label>
                            <select id="gender" name="gender">
                                <option value="">Select gender</option>
                                <?php foreach (['Male', 'Female', 'Prefer not to say'] as $genderOption): ?>
                                    <option value="<?= h($genderOption); ?>" <?= $formData['gender'] === $genderOption ? 'selected' : ''; ?>>
                                        <?= h($genderOption); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-field form-field-full">
                            <label for="profile_photo">Profile Photo Upload</label>
                            <div class="photo-upload-row">
                                <label class="file-upload-button" for="profile_photo">Choose Image</label>
                                <input type="file" id="profile_photo" name="profile_photo" accept="image/png,image/jpeg,image/webp" data-photo-input>
                                <div class="photo-preview" data-photo-preview>
                                    <img src="" alt="Student photo preview" hidden>
                                    <span data-photo-placeholder>Image preview will appear here</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>

                <section class="step-card">
                    <div class="step-card-header">
                        <span class="step-number">2</span>
                        <div>
                            <h2>Academic Information</h2>
                            <p>Assign the student to the correct grade, section, and academic year.</p>
                        </div>
                    </div>

                    <div class="form-grid enrollment-grid">
                        <div class="form-field">
                            <label for="grade">Grade Level</label>
                            <select id="grade" name="grade" required>
                                <option value="">Select grade level</option>
                                <?php foreach (range(1, 12) as $gradeNumber): ?>
                                    <?php $gradeLabel = 'Grade ' . $gradeNumber; ?>
                                    <option value="<?= h($gradeLabel); ?>" <?= $formData['grade'] === $gradeLabel ? 'selected' : ''; ?>>
                                        <?= h($gradeLabel); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-field">
                            <label for="section">Section</label>
                            <input type="text" id="section" name="section" value="<?= h($formData['section']); ?>" required>
                        </div>

                        <div class="form-field">
                            <label for="academic_year">Academic Year</label>
                            <select id="academic_year" name="academic_year" required>
                                <?php foreach ($academicYearOptions as $academicYearOption): ?>
                                    <option value="<?= h($academicYearOption); ?>" <?= $formData['academic_year'] === $academicYearOption ? 'selected' : ''; ?>>
                                        <?= h($academicYearOption); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-field">
                            <label for="student_code">Student ID</label>
                            <input
                                type="text"
                                id="student_code"
                                name="student_code"
                                value="<?= h($formData['student_code']); ?>"
                                data-student-id-input
                                data-regenerate-on-load="<?= is_post_request() ? 'false' : 'true'; ?>"
                                required
                            >
                        </div>

                        <div class="form-field form-field-full">
                            <label for="previous_school">Previous School</label>
                            <input type="text" id="previous_school" name="previous_school" value="<?= h($formData['previous_school']); ?>">
                        </div>
                    </div>
                </section>

                <section class="step-card">
                    <div class="step-card-header">
                        <span class="step-number">3</span>
                        <div>
                            <h2>Guardian / Contact Information</h2>
                            <p>Capture the primary guardian and the contact details used by the school.</p>
                        </div>
                    </div>

                    <div class="form-grid enrollment-grid">
                        <div class="form-field">
                            <label for="guardian_first_name">Guardian First Name</label>
                            <input type="text" id="guardian_first_name" name="guardian_first_name" value="<?= h($formData['guardian_first_name']); ?>" required>
                        </div>

                        <div class="form-field">
                            <label for="guardian_last_name">Guardian Last Name</label>
                            <input type="text" id="guardian_last_name" name="guardian_last_name" value="<?= h($formData['guardian_last_name']); ?>" required>
                        </div>

                        <div class="form-field">
                            <label for="relationship">Relationship</label>
                            <select id="relationship" name="relationship" required>
                                <option value="">Select relationship</option>
                                <?php foreach (['Mother', 'Father', 'Guardian', 'Other'] as $relationshipOption): ?>
                                    <option value="<?= h($relationshipOption); ?>" <?= $formData['relationship'] === $relationshipOption ? 'selected' : ''; ?>>
                                        <?= h($relationshipOption); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-field">
                            <label for="guardian_email">Email Address</label>
                            <input type="email" id="guardian_email" name="guardian_email" value="<?= h($formData['guardian_email']); ?>" required>
                        </div>

                        <div class="form-field">
                            <label for="guardian_phone">Phone Number</label>
                            <input type="text" id="guardian_phone" name="guardian_phone" value="<?= h($formData['guardian_phone']); ?>" required>
                        </div>

                        <div class="form-field form-field-full">
                            <label for="guardian_address">Home Address</label>
                            <textarea id="guardian_address" name="guardian_address" rows="4" required><?= h($formData['guardian_address']); ?></textarea>
                        </div>
                    </div>
                </section>

                <section class="step-card">
                    <div class="step-card-header">
                        <span class="step-number">4</span>
                        <div>
                            <h2>Financial Setup</h2>
                            <p>Define the annual fee, payment plan, down payment, and preferred payment method.</p>
                        </div>
                    </div>

                    <div class="form-grid enrollment-grid">
                        <div class="form-field">
                            <label for="total_annual_fee">Total Annual Fee</label>
                            <input type="number" step="0.01" min="0" id="total_annual_fee" name="total_annual_fee" value="<?= h($formData['total_annual_fee']); ?>" required>
                        </div>

                        <div class="form-field">
                            <label for="payment_plan">Payment Plan</label>
                            <select id="payment_plan" name="payment_plan" required>
                                <option value="">Select payment plan</option>
                                <option value="full" <?= $formData['payment_plan'] === 'full' ? 'selected' : ''; ?>>Full Payment</option>
                                <option value="2_installments" <?= $formData['payment_plan'] === '2_installments' ? 'selected' : ''; ?>>2 Installments</option>
                                <option value="6_installments" <?= $formData['payment_plan'] === '6_installments' ? 'selected' : ''; ?>>6 Installments</option>
                                <option value="12_installments" <?= $formData['payment_plan'] === '12_installments' ? 'selected' : ''; ?>>12 Installments</option>
                            </select>
                        </div>

                        <div class="form-field">
                            <label for="down_payment">Down Payment Amount</label>
                            <input type="number" step="0.01" min="0" id="down_payment" name="down_payment" value="<?= h($formData['down_payment']); ?>" required>
                        </div>

                        <div class="form-field">
                            <label for="payment_method">Payment Method</label>
                            <select id="payment_method" name="payment_method" required>
                                <option value="">Select payment method</option>
                                <?php foreach (['Cash', 'Bank Transfer', 'GCash', 'Maya'] as $paymentMethodOption): ?>
                                    <option value="<?= h($paymentMethodOption); ?>" <?= $formData['payment_method'] === $paymentMethodOption ? 'selected' : ''; ?>>
                                        <?= h($paymentMethodOption); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </section>

                <div class="form-actions">
                    <button type="submit" class="button button-primary">Save &amp; Enroll</button>
                    <button type="reset" class="button button-secondary" data-form-reset>Reset Form</button>
                    <a href="<?= h(app_url('dashboard.php')); ?>" class="back-link">Back to Dashboard</a>
                </div>
            </form>
        </main>
    </div>

    <script src="<?= h(app_url('assets/js/main.js')); ?>"></script>
</body>
</html>
