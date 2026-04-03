<?php

require_once __DIR__ . '/includes/auth_check.php';

$adminActivePage = 'dashboard';
$adminPageTitle = 'Admin Dashboard';
$currentAcademicYear = admin_current_academic_year();
$today = (new DateTimeImmutable('today'))->format('Y-m-d');

function admin_count_consecutive_absences(PDO $pdo): int
{
    $statement = $pdo->prepare(
        'SELECT student_id, date
         FROM attendance
         WHERE status = :status
         ORDER BY student_id ASC, date DESC'
    );
    $statement->execute(['status' => 'absent']);
    $rows = $statement->fetchAll();

    $studentDates = [];
    foreach ($rows as $row) {
        $studentDates[(int) $row['student_id']][] = $row['date'];
    }

    $count = 0;
    foreach ($studentDates as $dates) {
        $streak = 0;
        $previousDate = null;
        foreach ($dates as $date) {
            $currentDate = new DateTimeImmutable((string) $date);
            if ($previousDate === null || $previousDate->modify('-1 day')->format('Y-m-d') === $currentDate->format('Y-m-d')) {
                $streak++;
            } else {
                $streak = 1;
            }

            $previousDate = $currentDate;
            if ($streak >= 3) {
                $count++;
                break;
            }
        }
    }

    return $count;
}

$totalStudentsStmt = db()->prepare('SELECT COUNT(*) AS aggregate_value FROM students');
$totalStudentsStmt->execute();
$totalStudents = (int) ($totalStudentsStmt->fetch()['aggregate_value'] ?? 0);

$totalTeachersStmt = db()->prepare('SELECT COUNT(*) AS aggregate_value FROM teachers WHERE status = :status');
$totalTeachersStmt->execute(['status' => 'active']);
$totalTeachers = (int) ($totalTeachersStmt->fetch()['aggregate_value'] ?? 0);

$presentTodayStmt = db()->prepare('SELECT COUNT(*) AS aggregate_value FROM attendance WHERE date = :today AND status = :status');
$presentTodayStmt->execute(['today' => $today, 'status' => 'present']);
$presentToday = (int) ($presentTodayStmt->fetch()['aggregate_value'] ?? 0);

$absentTodayStmt = db()->prepare('SELECT COUNT(*) AS aggregate_value FROM attendance WHERE date = :today AND status = :status');
$absentTodayStmt->execute(['today' => $today, 'status' => 'absent']);
$absentToday = (int) ($absentTodayStmt->fetch()['aggregate_value'] ?? 0);

$totalCollectedStmt = db()->prepare('SELECT COALESCE(SUM(amount), 0) AS aggregate_value FROM payments WHERE status = :status');
$totalCollectedStmt->execute(['status' => 'paid']);
$totalCollected = (float) ($totalCollectedStmt->fetch()['aggregate_value'] ?? 0);

$pendingFeesStmt = db()->prepare('SELECT COALESCE(SUM(amount), 0) AS aggregate_value FROM payments WHERE status = :status');
$pendingFeesStmt->execute(['status' => 'pending']);
$pendingFees = (float) ($pendingFeesStmt->fetch()['aggregate_value'] ?? 0);

$trendStartDate = (new DateTimeImmutable('today'))->modify('-29 days')->format('Y-m-d');
$attendanceTrendStmt = db()->prepare(
    'SELECT date, status, COUNT(*) AS total_count
     FROM attendance
     WHERE date BETWEEN :start_date AND :end_date
     GROUP BY date, status
     ORDER BY date ASC'
);
$attendanceTrendStmt->execute([
    'start_date' => $trendStartDate,
    'end_date' => $today,
]);
$trendRows = $attendanceTrendStmt->fetchAll();
$trendMap = [];
foreach ($trendRows as $row) {
    $trendMap[$row['date']][$row['status']] = (int) $row['total_count'];
}

$attendanceTrend = [
    'labels' => [],
    'present' => [],
    'absent' => [],
];
$trendCursor = new DateTimeImmutable($trendStartDate);
for ($index = 0; $index < 30; $index++) {
    $dateKey = $trendCursor->format('Y-m-d');
    $attendanceTrend['labels'][] = $trendCursor->format('M d');
    $attendanceTrend['present'][] = (int) ($trendMap[$dateKey]['present'] ?? 0);
    $attendanceTrend['absent'][] = (int) ($trendMap[$dateKey]['absent'] ?? 0);
    $trendCursor = $trendCursor->modify('+1 day');
}

$gradeEnrollmentStmt = db()->prepare(
    'SELECT grade, COUNT(*) AS total_count
     FROM students
     GROUP BY grade
     ORDER BY grade ASC'
);
$gradeEnrollmentStmt->execute();
$gradeRows = $gradeEnrollmentStmt->fetchAll();
$gradeEnrollment = [
    'labels' => array_column($gradeRows, 'grade'),
    'counts' => array_map(static fn (array $row): int => (int) $row['total_count'], $gradeRows),
];

$recentEnrollmentsStmt = db()->prepare(
    'SELECT first_name, last_name, grade, section, enrolled_at, enrollment_status
     FROM students
     ORDER BY enrolled_at DESC
     LIMIT 8'
);
$recentEnrollmentsStmt->execute();
$recentEnrollments = $recentEnrollmentsStmt->fetchAll();

$paymentActivityStmt = db()->prepare(
    'SELECT s.first_name, s.last_name, p.amount, p.payment_method, p.payment_date, p.status
     FROM payments p
     INNER JOIN students s ON s.id = p.student_id
     ORDER BY p.payment_date DESC, p.id DESC
     LIMIT 8'
);
$paymentActivityStmt->execute();
$paymentActivity = $paymentActivityStmt->fetchAll();

$pendingPaymentsAlertStmt = db()->prepare('SELECT COUNT(DISTINCT student_id) AS aggregate_value FROM payments WHERE status = :status');
$pendingPaymentsAlertStmt->execute(['status' => 'pending']);
$pendingPaymentsAlert = (int) ($pendingPaymentsAlertStmt->fetch()['aggregate_value'] ?? 0);

$consecutiveAbsencesAlert = admin_count_consecutive_absences(db());

$nextEventStmt = db()->prepare(
    'SELECT title, event_date, category
     FROM calendar_events
     WHERE event_date >= :today
     ORDER BY event_date ASC
     LIMIT 1'
);
$nextEventStmt->execute(['today' => $today]);
$nextEvent = $nextEventStmt->fetch();

if (isset($_GET['export']) && $_GET['export'] === '1') {
    admin_csv_headers('admin-dashboard-summary.csv');
    $output = fopen('php://output', 'wb');
    fputcsv($output, ['Metric', 'Value']);
    fputcsv($output, ['Total Students', $totalStudents]);
    fputcsv($output, ['Total Teachers', $totalTeachers]);
    fputcsv($output, ['Present Today', $presentToday]);
    fputcsv($output, ['Absent Today', $absentToday]);
    fputcsv($output, ['Total Collected', $totalCollected]);
    fputcsv($output, ['Pending Fees', $pendingFees]);
    fclose($output);
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard | AGAPE</title>
    <link rel="stylesheet" href="<?= h(admin_url('assets/css/admin_style.css')); ?>">
</head>
<body class="admin-page">
<?php include __DIR__ . '/includes/header.php'; ?>
    <section class="admin-hero-banner">
        <div>
            <h2>School Overview</h2>
            <p>Academic Year <?= h($currentAcademicYear); ?> - Real-time data across all grades</p>
        </div>
        <a class="admin-button admin-button-primary" href="<?= h(admin_url('index.php?export=1')); ?>">Generate Report</a>
    </section>

    <section class="admin-kpi-grid admin-kpi-grid-six">
        <article class="admin-kpi-card accent-blue"><span>Total Students</span><strong><?= h((string) $totalStudents); ?></strong></article>
        <article class="admin-kpi-card accent-purple"><span>Total Teachers</span><strong><?= h((string) $totalTeachers); ?></strong></article>
        <article class="admin-kpi-card accent-green"><span>Present Today</span><strong><?= h((string) $presentToday); ?></strong></article>
        <article class="admin-kpi-card accent-red"><span>Absent Today</span><strong><?= h((string) $absentToday); ?></strong></article>
        <article class="admin-kpi-card accent-green"><span>Total Collected</span><strong><?= h(admin_currency($totalCollected)); ?></strong></article>
        <article class="admin-kpi-card accent-orange"><span>Pending Fees</span><strong><?= h(admin_currency($pendingFees)); ?></strong></article>
    </section>

    <section class="admin-two-column-grid">
        <article class="admin-card admin-chart-card">
            <div class="admin-card-header"><h3>Attendance Trend - Last 30 Days</h3></div>
            <canvas id="attendanceTrendChart"></canvas>
        </article>
        <article class="admin-card admin-chart-card">
            <div class="admin-card-header"><h3>Enrollment by Grade</h3></div>
            <canvas id="gradeEnrollmentChart"></canvas>
        </article>
    </section>

    <section class="admin-two-column-grid">
        <article class="admin-card">
            <div class="admin-card-header"><h3>Recent Enrollments</h3></div>
            <div class="admin-table-wrapper">
                <table class="admin-table">
                    <thead>
                        <tr><th>Student Name</th><th>Grade</th><th>Section</th><th>Enrolled Date</th><th>Status</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recentEnrollments as $student): ?>
                            <tr>
                                <td><?= h(trim($student['first_name'] . ' ' . $student['last_name'])); ?></td>
                                <td><?= h((string) $student['grade']); ?></td>
                                <td><?= h((string) $student['section']); ?></td>
                                <td><?= h(admin_format_date((string) $student['enrolled_at'])); ?></td>
                                <td><span class="admin-status-badge <?= h(admin_student_status_class((string) ($student['enrollment_status'] ?? 'active'))); ?>"><?= h(admin_student_status_label((string) ($student['enrollment_status'] ?? 'active'))); ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </article>

        <article class="admin-card">
            <div class="admin-card-header"><h3>Payment Activity</h3></div>
            <div class="admin-table-wrapper">
                <table class="admin-table">
                    <thead>
                        <tr><th>Student Name</th><th>Amount</th><th>Method</th><th>Date</th><th>Status</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($paymentActivity as $payment): ?>
                            <tr>
                                <td><?= h(trim($payment['first_name'] . ' ' . $payment['last_name'])); ?></td>
                                <td><?= h(admin_currency((float) $payment['amount'])); ?></td>
                                <td><?= h((string) $payment['payment_method']); ?></td>
                                <td><?= h(admin_format_date((string) $payment['payment_date'])); ?></td>
                                <td><span class="admin-status-badge <?= h($payment['status'] === 'paid' ? 'is-green' : ($payment['status'] === 'pending' ? 'is-orange' : 'is-gray')); ?>"><?= h(ucfirst((string) $payment['status'])); ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </article>
    </section>

    <section class="admin-card">
        <div class="admin-card-header"><h3>System Alerts</h3></div>
        <div class="admin-alert-grid">
            <article class="admin-inline-alert accent-orange">
                <strong>Pending Payments</strong>
                <p><?= h((string) $pendingPaymentsAlert); ?> students have pending installments.</p>
            </article>
            <article class="admin-inline-alert accent-red">
                <strong>Consecutive Absences</strong>
                <p><?= h((string) $consecutiveAbsencesAlert); ?> students are absent 3 or more days in a row.</p>
            </article>
            <article class="admin-inline-alert accent-blue">
                <strong>Upcoming Events</strong>
                <p><?= $nextEvent !== false ? h((string) $nextEvent['title'] . ' on ' . admin_format_date((string) $nextEvent['event_date'])) : 'No upcoming events scheduled.'; ?></p>
            </article>
        </div>
    </section>

    <script>
        window.adminPageData = {
            dashboard: {
                attendanceTrend: <?= json_encode($attendanceTrend, JSON_UNESCAPED_UNICODE); ?>,
                gradeEnrollment: <?= json_encode($gradeEnrollment, JSON_UNESCAPED_UNICODE); ?>
            }
        };
    </script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.5.1/dist/chart.umd.min.js"></script>
    <script src="<?= h(admin_url('assets/js/admin_main.js')); ?>"></script>
</main>
</div>
</div>
</body>
</html>

