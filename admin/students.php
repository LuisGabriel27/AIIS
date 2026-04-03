<?php

require_once __DIR__ . '/includes/auth_check.php';

$adminActivePage = 'students';
$adminPageTitle = 'Student Records';
$successMessage = admin_get_flash('success');

if (admin_is_post() && isset($_POST['archive_student_id'])) {
    $archiveStatement = db()->prepare('UPDATE students SET enrollment_status = :status WHERE id = :id');
    $archiveStatement->execute([
        'status' => 'inactive',
        'id' => (int) $_POST['archive_student_id'],
    ]);

    admin_set_flash('success', 'Student record archived successfully.');
    admin_redirect(admin_url('students.php'));
}

$studentsStatement = db()->prepare(
    'SELECT
        s.id,
        s.first_name,
        s.last_name,
        s.student_code,
        s.date_of_birth,
        s.gender,
        s.grade,
        s.section,
        s.academic_year,
        s.previous_school,
        s.avatar_url,
        s.enrollment_status,
        s.adviser_teacher_id,
        g.first_name AS guardian_first_name,
        g.last_name AS guardian_last_name,
        g.email AS guardian_email,
        g.phone AS guardian_phone,
        g.relationship AS guardian_relationship,
        ef.total_annual_fee,
        ef.payment_plan,
        COALESCE(paid_summary.amount_paid, 0) AS amount_paid,
        COALESCE(balance_summary.remaining_balance, 0) AS remaining_balance
     FROM students s
     LEFT JOIN guardians g ON g.id = s.guardian_id
     LEFT JOIN enrollment_fees ef ON ef.student_id = s.id
     LEFT JOIN (
        SELECT student_id, SUM(amount) AS amount_paid
        FROM payments
        WHERE status = :paid_status
        GROUP BY student_id
     ) AS paid_summary ON paid_summary.student_id = s.id
     LEFT JOIN (
        SELECT student_id, SUM(amount) AS remaining_balance
        FROM payments
        WHERE status <> :paid_status_duplicate
        GROUP BY student_id
     ) AS balance_summary ON balance_summary.student_id = s.id
     ORDER BY s.last_name ASC, s.first_name ASC'
);
$studentsStatement->execute([
    'paid_status' => 'paid',
    'paid_status_duplicate' => 'paid',
]);
$students = $studentsStatement->fetchAll();

$attendanceStatement = db()->prepare(
    'SELECT date, status
     FROM attendance
     WHERE student_id = :student_id
     ORDER BY date DESC
     LIMIT 7'
);

$studentProfiles = [];
$sectionOptions = [];
$academicYearOptions = [];
foreach ($students as $student) {
    $attendanceStatement->execute(['student_id' => (int) $student['id']]);
    $recentAttendance = $attendanceStatement->fetchAll();
    $studentProfiles[(int) $student['id']] = [
        'id' => (int) $student['id'],
        'avatar' => $student['avatar_url'] ? app_url((string) $student['avatar_url']) : null,
        'name' => trim($student['first_name'] . ' ' . $student['last_name']),
        'studentCode' => (string) $student['student_code'],
        'grade' => (string) $student['grade'],
        'section' => (string) $student['section'],
        'dateOfBirth' => admin_format_date((string) $student['date_of_birth']),
        'gender' => (string) $student['gender'],
        'guardianName' => trim(($student['guardian_first_name'] ?? '') . ' ' . ($student['guardian_last_name'] ?? '')),
        'guardianEmail' => (string) ($student['guardian_email'] ?? ''),
        'guardianPhone' => (string) ($student['guardian_phone'] ?? ''),
        'guardianRelationship' => (string) ($student['guardian_relationship'] ?? ''),
        'totalFee' => admin_currency((float) ($student['total_annual_fee'] ?? 0)),
        'amountPaid' => admin_currency((float) ($student['amount_paid'] ?? 0)),
        'remainingBalance' => admin_currency((float) ($student['remaining_balance'] ?? 0)),
        'paymentPlan' => admin_payment_plan_label((string) ($student['payment_plan'] ?? '')),
        'attendance' => array_map(
            static fn (array $record): array => [
                'date' => admin_format_date((string) $record['date'], 'M d'),
                'status' => (string) $record['status'],
            ],
            $recentAttendance
        ),
        'editUrl' => admin_url('students_edit.php?id=' . (int) $student['id']),
    ];

    if ($student['section'] !== null && $student['section'] !== '') {
        $sectionOptions[(string) $student['section']] = true;
    }

    if ($student['academic_year'] !== null && $student['academic_year'] !== '') {
        $academicYearOptions[(string) $student['academic_year']] = true;
    }
}

ksort($sectionOptions);
ksort($academicYearOptions);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Students | AGAPE Admin</title>
    <link rel="stylesheet" href="<?= h(admin_url('assets/css/admin_style.css')); ?>">
</head>
<body class="admin-page">
<?php include __DIR__ . '/includes/header.php'; ?>
    <section class="admin-page-heading">
        <div>
            <h2>Student Records</h2>
            <p>Manage all enrolled students</p>
        </div>
        <a class="admin-button admin-button-primary" href="<?= h(admin_url('enrollment.php')); ?>">+ Add Student</a>
    </section>

    <?php if ($successMessage !== null): ?>
        <div class="admin-alert admin-alert-success"><?= h($successMessage); ?></div>
    <?php endif; ?>

    <section class="admin-card admin-filter-card">
        <div class="admin-students-toolbar">
            <input type="search" placeholder="Search by name or Student ID" data-student-search>
            <select data-student-grade>
                <option value="">All Grades</option>
                <?php foreach (admin_grade_options() as $gradeOption): ?>
                    <option value="<?= h($gradeOption); ?>"><?= h($gradeOption); ?></option>
                <?php endforeach; ?>
            </select>
            <select data-student-section>
                <option value="">All Sections</option>
                <?php foreach (array_keys($sectionOptions) as $sectionOption): ?>
                    <option value="<?= h($sectionOption); ?>"><?= h($sectionOption); ?></option>
                <?php endforeach; ?>
            </select>
            <select data-student-year>
                <option value="">All Academic Years</option>
                <?php foreach (array_keys($academicYearOptions) as $yearOption): ?>
                    <option value="<?= h($yearOption); ?>"><?= h($yearOption); ?></option>
                <?php endforeach; ?>
            </select>
            <button type="button" class="admin-button admin-button-secondary" data-export-table="students-table">Export CSV</button>
        </div>
    </section>

    <section class="admin-card">
        <div class="admin-table-wrapper">
            <table class="admin-table admin-table-striped" id="students-table" data-paginated-table="15">
                <thead>
                    <tr>
                        <th>Avatar</th>
                        <th>Student Name</th>
                        <th>Student ID</th>
                        <th>Grade</th>
                        <th>Section</th>
                        <th>Guardian Name</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($students as $student): ?>
                        <tr data-student-row data-name="<?= h(strtolower(trim($student['first_name'] . ' ' . $student['last_name']))); ?>" data-code="<?= h(strtolower((string) $student['student_code'])); ?>" data-grade="<?= h((string) $student['grade']); ?>" data-section="<?= h((string) $student['section']); ?>" data-year="<?= h((string) $student['academic_year']); ?>">
                            <td><span class="admin-table-avatar"><?= h(initials($student['first_name'], $student['last_name'])); ?></span></td>
                            <td><?= h(trim($student['first_name'] . ' ' . $student['last_name'])); ?></td>
                            <td><?= h((string) $student['student_code']); ?></td>
                            <td><?= h((string) $student['grade']); ?></td>
                            <td><?= h((string) $student['section']); ?></td>
                            <td><?= h(trim(($student['guardian_first_name'] ?? '') . ' ' . ($student['guardian_last_name'] ?? ''))); ?></td>
                            <td><span class="admin-status-badge <?= h(admin_student_status_class((string) ($student['enrollment_status'] ?? 'active'))); ?>"><?= h(admin_student_status_label((string) ($student['enrollment_status'] ?? 'active'))); ?></span></td>
                            <td>
                                <div class="admin-action-links">
                                    <button type="button" class="admin-inline-button" data-open-student-modal="<?= h((string) $student['id']); ?>">View</button>
                                    <a class="admin-inline-button" href="<?= h(admin_url('students_edit.php?id=' . (int) $student['id'])); ?>">Edit</a>
                                    <form method="post" class="inline-form" onsubmit="return confirm('Archive this student record?');">
                                        <input type="hidden" name="archive_student_id" value="<?= h((string) $student['id']); ?>">
                                        <button type="submit" class="admin-inline-button is-danger">Archive</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="admin-pagination" data-pagination="students-table"></div>
    </section>

    <div class="admin-modal" id="student-view-modal" aria-hidden="true">
        <div class="admin-modal-card admin-modal-large">
            <button type="button" class="admin-modal-close" data-close-modal>&times;</button>
            <div class="student-modal-header">
                <span class="admin-avatar student-modal-avatar" id="student-modal-avatar">ST</span>
                <div>
                    <h3 id="student-modal-name">Student Name</h3>
                    <p id="student-modal-code">Student ID</p>
                </div>
            </div>
            <div class="student-modal-grid">
                <section class="admin-subcard">
                    <h4>Student Profile</h4>
                    <dl class="admin-detail-list">
                        <div><dt>Grade</dt><dd id="student-modal-grade"></dd></div>
                        <div><dt>Section</dt><dd id="student-modal-section"></dd></div>
                        <div><dt>Date of Birth</dt><dd id="student-modal-dob"></dd></div>
                        <div><dt>Gender</dt><dd id="student-modal-gender"></dd></div>
                    </dl>
                </section>
                <section class="admin-subcard">
                    <h4>Guardian Info</h4>
                    <dl class="admin-detail-list">
                        <div><dt>Name</dt><dd id="student-modal-guardian-name"></dd></div>
                        <div><dt>Email</dt><dd id="student-modal-guardian-email"></dd></div>
                        <div><dt>Phone</dt><dd id="student-modal-guardian-phone"></dd></div>
                        <div><dt>Relationship</dt><dd id="student-modal-guardian-relationship"></dd></div>
                    </dl>
                </section>
                <section class="admin-subcard">
                    <h4>Financial Summary</h4>
                    <dl class="admin-detail-list">
                        <div><dt>Total Fee</dt><dd id="student-modal-total-fee"></dd></div>
                        <div><dt>Amount Paid</dt><dd id="student-modal-amount-paid"></dd></div>
                        <div><dt>Remaining Balance</dt><dd id="student-modal-remaining-balance"></dd></div>
                        <div><dt>Payment Plan</dt><dd id="student-modal-payment-plan"></dd></div>
                    </dl>
                </section>
                <section class="admin-subcard">
                    <h4>Last 7 Attendance Records</h4>
                    <div class="admin-attendance-badges" id="student-modal-attendance"></div>
                </section>
            </div>
            <a class="admin-button admin-button-primary" id="student-modal-edit-link" href="#">Edit Student</a>
        </div>
    </div>

    <script>
        window.adminPageData = {
            students: {
                profiles: <?= json_encode($studentProfiles, JSON_UNESCAPED_UNICODE); ?>
            }
        };
    </script>
    <script src="<?= h(admin_url('assets/js/admin_main.js')); ?>"></script>
</main>
</div>
</div>
</body>
</html>



