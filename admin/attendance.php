<?php

require_once __DIR__ . '/includes/auth_check.php';

$adminActivePage = 'attendance';
$adminPageTitle = 'Attendance Management';
$selectedDate = $_GET['date'] ?? (new DateTimeImmutable('today'))->format('Y-m-d');
$selectedGrade = trim($_GET['grade'] ?? '');
$selectedSection = trim($_GET['section'] ?? '');

$sectionStatement = db()->prepare('SELECT DISTINCT section FROM students WHERE section IS NOT NULL AND section <> "" ORDER BY section ASC');
$sectionStatement->execute();
$sections = array_map(static fn (array $row): string => (string) $row['section'], $sectionStatement->fetchAll());

$attendanceTableStatement = db()->prepare(
    'SELECT
        s.id,
        s.first_name,
        s.last_name,
        s.student_code,
        s.grade,
        s.section,
        COALESCE(a.status, :not_recorded) AS attendance_status,
        a.marked_by
     FROM students s
     LEFT JOIN attendance a ON a.student_id = s.id AND a.date = :attendance_date
     WHERE (:grade = "" OR s.grade = :grade_filter)
       AND (:section = "" OR s.section = :section_filter)
     ORDER BY s.grade ASC, s.section ASC, s.last_name ASC, s.first_name ASC'
);
$attendanceTableStatement->execute([
    'not_recorded' => 'not_recorded',
    'attendance_date' => $selectedDate,
    'grade' => $selectedGrade,
    'grade_filter' => $selectedGrade,
    'section' => $selectedSection,
    'section_filter' => $selectedSection,
]);
$attendanceRows = $attendanceTableStatement->fetchAll();

$presentCount = 0;
$absentCount = 0;
$notRecordedCount = 0;
foreach ($attendanceRows as $row) {
    if ($row['attendance_status'] === 'present') {
        $presentCount++;
    } elseif ($row['attendance_status'] === 'absent') {
        $absentCount++;
    } else {
        $notRecordedCount++;
    }
}

if (isset($_GET['export']) && $_GET['export'] === '1') {
    admin_csv_headers('attendance-' . $selectedDate . '.csv');
    $output = fopen('php://output', 'wb');
    fputcsv($output, ['Roll No.', 'Student Name', 'Student ID', 'Grade', 'Section', 'Status', 'Marked By']);
    foreach ($attendanceRows as $index => $row) {
        fputcsv($output, [
            $index + 1,
            trim($row['first_name'] . ' ' . $row['last_name']),
            $row['student_code'],
            $row['grade'],
            $row['section'],
            ucfirst(str_replace('_', ' ', $row['attendance_status'])),
            $row['marked_by'] ?? '',
        ]);
    }
    fclose($output);
    exit;
}

$selectedDateObject = new DateTimeImmutable($selectedDate);
$weekStart = $selectedDateObject->modify('monday this week');
$weekEnd = $weekStart->modify('+6 days');
$heatmapStatement = db()->prepare(
    'SELECT s.grade, a.date, SUM(CASE WHEN a.status = :present_status THEN 1 ELSE 0 END) AS present_total, COUNT(a.id) AS total_count
     FROM attendance a
     INNER JOIN students s ON s.id = a.student_id
     WHERE a.date BETWEEN :week_start AND :week_end
     GROUP BY s.grade, a.date'
);
$heatmapStatement->execute([
    'present_status' => 'present',
    'week_start' => $weekStart->format('Y-m-d'),
    'week_end' => $weekEnd->format('Y-m-d'),
]);
$heatmapRows = $heatmapStatement->fetchAll();
$heatmapMap = [];
foreach ($heatmapRows as $heatmapRow) {
    $percentage = (int) $heatmapRow['total_count'] > 0 ? (((int) $heatmapRow['present_total'] / (int) $heatmapRow['total_count']) * 100) : 0;
    $heatmapMap[$heatmapRow['grade']][$heatmapRow['date']] = round($percentage, 1);
}

$heatmapDays = [];
$heatmapCursor = $weekStart;
for ($dayIndex = 0; $dayIndex < 7; $dayIndex++) {
    $heatmapDays[] = [
        'label' => $heatmapCursor->format('D'),
        'date' => $heatmapCursor->format('Y-m-d'),
    ];
    $heatmapCursor = $heatmapCursor->modify('+1 day');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Attendance | AGAPE Admin</title>
    <link rel="stylesheet" href="<?= h(admin_url('assets/css/admin_style.css')); ?>">
</head>
<body class="admin-page">
<?php include __DIR__ . '/includes/header.php'; ?>
    <section class="admin-page-heading">
        <div>
            <h2>Attendance Management</h2>
            <p>Monitor and update attendance records by date, grade, and section</p>
        </div>
        <form method="get" class="admin-inline-filters">
            <input type="date" name="date" value="<?= h($selectedDate); ?>">
            <select name="grade">
                <option value="">All Grades</option>
                <?php foreach (admin_grade_options() as $gradeOption): ?>
                    <option value="<?= h($gradeOption); ?>" <?= $selectedGrade === $gradeOption ? 'selected' : ''; ?>><?= h($gradeOption); ?></option>
                <?php endforeach; ?>
            </select>
            <select name="section">
                <option value="">All Sections</option>
                <?php foreach ($sections as $sectionOption): ?>
                    <option value="<?= h($sectionOption); ?>" <?= $selectedSection === $sectionOption ? 'selected' : ''; ?>><?= h($sectionOption); ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="admin-button admin-button-secondary">Apply</button>
            <a class="admin-button admin-button-primary" href="<?= h(admin_url('attendance.php?date=' . urlencode($selectedDate) . '&grade=' . urlencode($selectedGrade) . '&section=' . urlencode($selectedSection) . '&export=1')); ?>">Export CSV</a>
        </form>
    </section>

    <section class="admin-kpi-grid">
        <article class="admin-kpi-card accent-green"><span>Present</span><strong id="attendance-present-count"><?= h((string) $presentCount); ?></strong></article>
        <article class="admin-kpi-card accent-red"><span>Absent</span><strong id="attendance-absent-count"><?= h((string) $absentCount); ?></strong></article>
        <article class="admin-kpi-card accent-gray"><span>Not Recorded</span><strong id="attendance-not-recorded-count"><?= h((string) $notRecordedCount); ?></strong></article>
    </section>

    <section class="admin-card">
        <div class="admin-table-wrapper">
            <table class="admin-table admin-table-striped" id="attendance-table">
                <thead>
                    <tr>
                        <th>Roll No.</th>
                        <th>Student Name</th>
                        <th>Student ID</th>
                        <th>Grade</th>
                        <th>Section</th>
                        <th>Status</th>
                        <th>Marked By</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($attendanceRows as $index => $row): ?>
                        <?php
                        $statusClass = $row['attendance_status'] === 'present' ? 'is-green' : ($row['attendance_status'] === 'absent' ? 'is-red' : 'is-gray');
                        $statusLabel = $row['attendance_status'] === 'not_recorded' ? 'Not Recorded' : ucfirst((string) $row['attendance_status']);
                        ?>
                        <tr data-attendance-row data-student-id="<?= h((string) $row['id']); ?>" data-status="<?= h((string) $row['attendance_status']); ?>">
                            <td><?= h((string) ($index + 1)); ?></td>
                            <td><?= h(trim($row['first_name'] . ' ' . $row['last_name'])); ?></td>
                            <td><?= h((string) $row['student_code']); ?></td>
                            <td><?= h((string) $row['grade']); ?></td>
                            <td><?= h((string) $row['section']); ?></td>
                            <td><span class="admin-status-badge <?= h($statusClass); ?>" data-attendance-status><?= h($statusLabel); ?></span></td>
                            <td data-marked-by><?= h((string) ($row['marked_by'] ?? admin_dash())); ?></td>
                            <td><button type="button" class="admin-inline-button" data-attendance-edit data-date="<?= h($selectedDate); ?>">Edit</button></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="admin-card">
        <div class="admin-card-header"><h3>Weekly Heatmap</h3></div>
        <div class="admin-heatmap">
            <div class="admin-heatmap-header"></div>
            <?php foreach ($heatmapDays as $day): ?>
                <div class="admin-heatmap-header"><?= h($day['label']); ?></div>
            <?php endforeach; ?>
            <?php foreach (admin_grade_options() as $gradeOption): ?>
                <div class="admin-heatmap-grade"><?= h($gradeOption); ?></div>
                <?php foreach ($heatmapDays as $day): ?>
                    <?php
                    $percentage = $heatmapMap[$gradeOption][$day['date']] ?? 0;
                    $cellClass = $percentage > 90 ? 'is-green' : ($percentage >= 70 ? 'is-yellow' : 'is-red');
                    ?>
                    <div class="admin-heatmap-cell <?= h($cellClass); ?>" title="<?= h((string) $percentage); ?>% present"></div>
                <?php endforeach; ?>
            <?php endforeach; ?>
        </div>
    </section>

    <script>
        window.adminPageData = {
            attendance: {
                updateUrl: <?= json_encode(admin_url('ajax/update_attendance.php')); ?>,
                selectedDate: <?= json_encode($selectedDate); ?>,
                markedByName: <?= json_encode(admin_full_name($adminUser)); ?>
            }
        };
    </script>
    <script src="<?= h(admin_url('assets/js/admin_main.js')); ?>"></script>
</main>
</div>
</div>
</body>
</html>

