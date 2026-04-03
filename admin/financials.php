<?php

require_once __DIR__ . '/includes/auth_check.php';

$adminActivePage = 'financials';
$adminPageTitle = 'Financial Management';
$selectedAcademicYear = trim($_GET['academic_year'] ?? admin_current_academic_year());

$academicYearStatement = db()->prepare('SELECT DISTINCT academic_year FROM students WHERE academic_year IS NOT NULL AND academic_year <> "" ORDER BY academic_year DESC');
$academicYearStatement->execute();
$academicYearOptions = array_map(static fn (array $row): string => (string) $row['academic_year'], $academicYearStatement->fetchAll());
if ($academicYearOptions === []) {
    $academicYearOptions[] = $selectedAcademicYear;
}

$summaryRevenueStmt = db()->prepare(
    'SELECT COALESCE(SUM(ef.total_annual_fee), 0) AS total_value
     FROM enrollment_fees ef
     INNER JOIN students s ON s.id = ef.student_id
     WHERE s.academic_year = :academic_year'
);
$summaryRevenueStmt->execute(['academic_year' => $selectedAcademicYear]);
$totalAnnualRevenue = (float) ($summaryRevenueStmt->fetch()['total_value'] ?? 0);

$totalCollectedStmt = db()->prepare(
    'SELECT COALESCE(SUM(p.amount), 0) AS total_value
     FROM payments p
     INNER JOIN students s ON s.id = p.student_id
     WHERE p.status = :status AND s.academic_year = :academic_year'
);
$totalCollectedStmt->execute(['status' => 'paid', 'academic_year' => $selectedAcademicYear]);
$totalCollected = (float) ($totalCollectedStmt->fetch()['total_value'] ?? 0);

$outstandingStmt = db()->prepare(
    'SELECT COALESCE(SUM(p.amount), 0) AS total_value
     FROM payments p
     INNER JOIN students s ON s.id = p.student_id
     WHERE p.status = :status AND s.academic_year = :academic_year'
);
$outstandingStmt->execute(['status' => 'pending', 'academic_year' => $selectedAcademicYear]);
$outstandingBalance = (float) ($outstandingStmt->fetch()['total_value'] ?? 0);

$overdueStmt = db()->prepare(
    'SELECT COALESCE(SUM(p.amount), 0) AS total_value
     FROM payments p
     INNER JOIN students s ON s.id = p.student_id
     WHERE p.status = :status AND p.due_date < :today AND s.academic_year = :academic_year'
);
$overdueStmt->execute([
    'status' => 'pending',
    'today' => (new DateTimeImmutable('today'))->format('Y-m-d'),
    'academic_year' => $selectedAcademicYear,
]);
$overduePayments = (float) ($overdueStmt->fetch()['total_value'] ?? 0);

$monthlyCollectionsStmt = db()->prepare(
    'SELECT MONTH(payment_date) AS payment_month, COALESCE(SUM(amount), 0) AS total_value
     FROM payments p
     INNER JOIN students s ON s.id = p.student_id
     WHERE p.status = :status AND s.academic_year = :academic_year
     GROUP BY MONTH(payment_date)'
);
$monthlyCollectionsStmt->execute([
    'status' => 'paid',
    'academic_year' => $selectedAcademicYear,
]);
$monthlyCollectionsRows = $monthlyCollectionsStmt->fetchAll();
$monthlyCollectionsMap = [];
foreach ($monthlyCollectionsRows as $row) {
    $monthlyCollectionsMap[(int) $row['payment_month']] = (float) $row['total_value'];
}

$revenueChart = [
    'labels' => ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'],
    'values' => [],
];
for ($month = 1; $month <= 12; $month++) {
    $revenueChart['values'][] = $monthlyCollectionsMap[$month] ?? 0;
}

$paymentBreakdownStmt = db()->prepare(
    'SELECT p.status, COUNT(*) AS total_count
     FROM payments p
     INNER JOIN students s ON s.id = p.student_id
     WHERE s.academic_year = :academic_year
     GROUP BY p.status'
);
$paymentBreakdownStmt->execute(['academic_year' => $selectedAcademicYear]);
$breakdownRows = $paymentBreakdownStmt->fetchAll();
$paymentBreakdown = ['paid' => 0, 'pending' => 0, 'upcoming' => 0];
foreach ($breakdownRows as $row) {
    $paymentBreakdown[$row['status']] = (int) $row['total_count'];
}

$paymentsStmt = db()->prepare(
    'SELECT
        p.id,
        s.first_name,
        s.last_name,
        s.grade,
        p.installment_label,
        p.amount,
        p.due_date,
        p.payment_date,
        p.payment_method,
        p.status,
        p.receipt_number
     FROM payments p
     INNER JOIN students s ON s.id = p.student_id
     WHERE s.academic_year = :academic_year
     ORDER BY COALESCE(p.payment_date, p.due_date) DESC, p.id DESC'
);
$paymentsStmt->execute(['academic_year' => $selectedAcademicYear]);
$payments = $paymentsStmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Financials | AGAPE Admin</title>
    <link rel="stylesheet" href="<?= h(admin_url('assets/css/admin_style.css')); ?>">
</head>
<body class="admin-page">
<?php include __DIR__ . '/includes/header.php'; ?>
    <section class="admin-page-heading">
        <div>
            <h2>Financial Management</h2>
            <p>Track collections, outstanding balances, and payment activity</p>
        </div>
        <form method="get" class="admin-inline-filters">
            <select name="academic_year">
                <?php foreach ($academicYearOptions as $academicYearOption): ?>
                    <option value="<?= h($academicYearOption); ?>" <?= $selectedAcademicYear === $academicYearOption ? 'selected' : ''; ?>><?= h($academicYearOption); ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="admin-button admin-button-secondary">Apply</button>
            <button type="button" class="admin-button admin-button-primary" data-export-table="financials-table">Export Report</button>
        </form>
    </section>

    <section class="admin-kpi-grid admin-kpi-grid-four">
        <article class="admin-kpi-card accent-blue"><span>Total Annual Revenue</span><strong><?= h(admin_currency($totalAnnualRevenue)); ?></strong></article>
        <article class="admin-kpi-card accent-green"><span>Total Collected</span><strong><?= h(admin_currency($totalCollected)); ?></strong></article>
        <article class="admin-kpi-card accent-orange"><span>Outstanding Balance</span><strong><?= h(admin_currency($outstandingBalance)); ?></strong></article>
        <article class="admin-kpi-card accent-red"><span>Overdue Payments</span><strong><?= h(admin_currency($overduePayments)); ?></strong></article>
    </section>

    <section class="admin-two-column-grid">
        <article class="admin-card admin-chart-card">
            <div class="admin-card-header"><h3>Revenue Chart</h3></div>
            <canvas id="revenueLineChart"></canvas>
        </article>
        <article class="admin-card admin-chart-card">
            <div class="admin-card-header"><h3>Payment Status Breakdown</h3></div>
            <canvas id="paymentBreakdownChart"></canvas>
        </article>
    </section>

    <section class="admin-card">
        <div class="admin-financial-filters">
            <select data-payment-status-filter><option value="">All Statuses</option><option value="paid">Paid</option><option value="pending">Pending</option><option value="upcoming">Upcoming</option></select>
            <select data-payment-grade-filter><option value="">All Grades</option><?php foreach (admin_grade_options() as $gradeOption): ?><option value="<?= h($gradeOption); ?>"><?= h($gradeOption); ?></option><?php endforeach; ?></select>
            <select data-payment-month-filter><option value="">All Months</option><?php foreach (['01' => 'January','02' => 'February','03' => 'March','04' => 'April','05' => 'May','06' => 'June','07' => 'July','08' => 'August','09' => 'September','10' => 'October','11' => 'November','12' => 'December'] as $monthValue => $monthLabel): ?><option value="<?= h($monthValue); ?>"><?= h($monthLabel); ?></option><?php endforeach; ?></select>
        </div>
        <div class="admin-table-wrapper">
            <table class="admin-table admin-table-striped" id="financials-table" data-paginated-table="15">
                <thead>
                    <tr>
                        <th>Student Name</th>
                        <th>Grade</th>
                        <th>Installment Label</th>
                        <th>Amount</th>
                        <th>Due Date</th>
                        <th>Payment Date</th>
                        <th>Method</th>
                        <th>Status</th>
                        <th>Receipt Link</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($payments as $payment): ?>
                        <tr data-payment-row data-status="<?= h((string) $payment['status']); ?>" data-grade="<?= h((string) $payment['grade']); ?>" data-month="<?= h((string) (new DateTimeImmutable((string) ($payment['payment_date'] ?: $payment['due_date'])))->format('m')); ?>">
                            <td><?= h(trim($payment['first_name'] . ' ' . $payment['last_name'])); ?></td>
                            <td><?= h((string) $payment['grade']); ?></td>
                            <td><?= h((string) $payment['installment_label']); ?></td>
                            <td><?= h(admin_currency((float) $payment['amount'])); ?></td>
                            <td><?= h(admin_format_date((string) $payment['due_date'])); ?></td>
                            <td><?= h(admin_format_date((string) $payment['payment_date'])); ?></td>
                            <td><?= h((string) ($payment['payment_method'] ?? admin_dash())); ?></td>
                            <td><span class="admin-status-badge <?= h($payment['status'] === 'paid' ? 'is-green' : ($payment['status'] === 'pending' ? 'is-orange' : 'is-gray')); ?>"><?= h(ucfirst((string) $payment['status'])); ?></span></td>
                            <td><?php if (!empty($payment['receipt_number'])): ?><a class="admin-inline-button" href="#payment-<?= h((string) $payment['id']); ?>"><?= h((string) $payment['receipt_number']); ?></a><?php else: ?><?= h(admin_dash()); ?><?php endif; ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="admin-pagination" data-pagination="financials-table"></div>
    </section>

    <script>
        window.adminPageData = {
            financials: {
                revenueChart: <?= json_encode($revenueChart, JSON_UNESCAPED_UNICODE); ?>,
                paymentBreakdown: <?= json_encode($paymentBreakdown, JSON_UNESCAPED_UNICODE); ?>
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

