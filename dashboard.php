<?php
declare(strict_types=1);

require_once __DIR__ . '/db/config.php';

$guardian = require_auth();
$student = null;
$payments = [];
$attendanceRecords = [];
$initialPayment = null;
$monthlyInstallment = null;
$nextPaymentDue = null;
$remainingBalance = 0.0;
$installmentsRemaining = 0;
$latestPaidReceipt = null;

$studentStatement = db()->prepare(
    'SELECT s.*, ef.total_annual_fee, ef.payment_plan, ef.down_payment, ef.preferred_payment_method
     FROM students s
     LEFT JOIN enrollment_fees ef ON ef.student_id = s.id
     WHERE s.guardian_id = :guardian_id
     ORDER BY s.id ASC
     LIMIT 1'
);
$studentStatement->execute(['guardian_id' => (int) $guardian['id']]);
$student = $studentStatement->fetch();

if ($student !== false && $student !== null) {
    $paymentsStatement = db()->prepare(
        'SELECT *
         FROM payments
         WHERE student_id = :student_id
         ORDER BY CASE WHEN installment_label = \'Down Payment\' THEN 0 ELSE 1 END, due_date ASC, id ASC'
    );
    $paymentsStatement->execute(['student_id' => (int) $student['id']]);
    $payments = $paymentsStatement->fetchAll();

    $attendanceStatement = db()->prepare(
        'SELECT *
         FROM attendance
         WHERE student_id = :student_id
         ORDER BY date DESC
         LIMIT 7'
    );
    $attendanceStatement->execute(['student_id' => (int) $student['id']]);
    $attendanceRecords = $attendanceStatement->fetchAll();

    foreach ($payments as $payment) {
        if ($initialPayment === null && in_array($payment['installment_label'], ['Down Payment', 'Full Payment'], true)) {
            $initialPayment = $payment;
        }

        if (
            $monthlyInstallment === null
            && !in_array($payment['installment_label'], ['Down Payment', 'Full Payment'], true)
        ) {
            $monthlyInstallment = $payment;
        }

        if ($nextPaymentDue === null && $payment['status'] !== 'paid') {
            $nextPaymentDue = $payment;
        }

        if ($payment['status'] !== 'paid') {
            $remainingBalance += (float) $payment['amount'];
            $installmentsRemaining++;
        }

        if (
            $payment['status'] === 'paid'
            && ($latestPaidReceipt === null || strcmp((string) ($payment['payment_date'] ?? ''), (string) ($latestPaidReceipt['payment_date'] ?? '')) > 0)
        ) {
            $latestPaidReceipt = $payment;
        }
    }

    if ($initialPayment === null && isset($payments[0])) {
        $initialPayment = $payments[0];
    }

    if ($monthlyInstallment === null && $initialPayment !== null) {
        $monthlyInstallment = $initialPayment;
    }
} else {
    $student = null;
}

$studentName = $student !== null ? trim(($student['first_name'] ?? '') . ' ' . ($student['last_name'] ?? '')) : '';
$studentGradeLevel = $student !== null ? trim(($student['grade'] ?? '') . ' - ' . ($student['section'] ?? '')) : '';

function receipt_attributes(array $payment, array $student): string
{
    $attributes = [
        'data-receipt-number' => (string) ($payment['receipt_number'] ?? '—'),
        'data-receipt-date' => format_date((string) ($payment['payment_date'] ?? $payment['due_date'] ?? '')),
        'data-receipt-student-name' => trim(($student['first_name'] ?? '') . ' ' . ($student['last_name'] ?? '')),
        'data-receipt-student-id' => (string) ($student['student_code'] ?? ''),
        'data-receipt-grade-level' => trim(($student['grade'] ?? '') . ' - ' . ($student['section'] ?? '')),
        'data-receipt-description' => (string) ($payment['installment_label'] ?? ''),
        'data-receipt-amount' => format_currency((float) ($payment['amount'] ?? 0)),
        'data-receipt-method' => (string) ($payment['payment_method'] ?? 'Bank Transfer'),
        'data-receipt-transaction-id' => (string) ($payment['transaction_id'] ?? '—'),
    ];

    $compiled = [];

    foreach ($attributes as $key => $value) {
        $compiled[] = $key . '="' . h($value) . '"';
    }

    return implode(' ', $compiled);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard | AGAPE Guardian Portal</title>
    <link rel="stylesheet" href="<?= h(app_url('assets/css/style.css')); ?>">
</head>
<body class="app-page">
    <div class="portal-shell">
        <?php include __DIR__ . '/includes/header.php'; ?>

        <main class="portal-content">
            <section class="welcome-section">
                <h1>Welcome Back, <?= h($guardian['first_name'] ?? 'Guardian'); ?></h1>
                <p>Here's your student's academic and financial overview</p>
            </section>

            <?php if ($student !== null): ?>
                <div class="dashboard-layout">
                    <section class="dashboard-main">
                        <article class="student-info-card">
                            <div class="student-card-main">
                                <div class="student-avatar-wrap">
                                    <div class="student-avatar">
                                        <?php if (!empty($student['avatar_url'])): ?>
                                            <img src="<?= h(app_url((string) $student['avatar_url'])); ?>" alt="<?= h($studentName); ?>">
                                        <?php else: ?>
                                            <span><?= h(initials($student['first_name'] ?? '', $student['last_name'] ?? '')); ?></span>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <div class="student-details">
                                    <h2><?= h($studentName); ?></h2>
                                    <p>Student ID: <?= h((string) $student['student_code']); ?></p>
                                    <p>Grade + Section: <?= h($studentGradeLevel); ?></p>
                                    <p>Academic Year: <?= h((string) ($student['academic_year'] ?? '')); ?></p>
                                </div>
                            </div>

                            <a href="#attendance-records" class="button button-light">View Progress</a>
                        </article>

                        <section class="dashboard-card">
                            <div class="section-heading">
                                <h2>Financial Summary</h2>
                            </div>

                            <div class="metrics-grid">
                                <article class="metric-card metric-card-green">
                                    <div class="metric-icon metric-icon-green">₱</div>
                                    <div>
                                        <span class="metric-label">Initial Payment</span>
                                        <strong><?= format_currency((float) ($initialPayment['amount'] ?? 0)); ?></strong>
                                        <p><?= $initialPayment !== null && !empty($initialPayment['payment_date']) ? 'Paid ' . h(format_date((string) $initialPayment['payment_date'])) : 'Due ' . h(format_date((string) ($initialPayment['due_date'] ?? ''))); ?></p>
                                    </div>
                                </article>

                                <article class="metric-card metric-card-blue">
                                    <div class="metric-icon metric-icon-blue">₱</div>
                                    <div>
                                        <span class="metric-label">Monthly Installment</span>
                                        <strong><?= format_currency((float) ($monthlyInstallment['amount'] ?? 0)); ?></strong>
                                        <p>Due 5th of each month</p>
                                    </div>
                                </article>

                                <article class="metric-card metric-card-orange">
                                    <div class="metric-icon metric-icon-orange">₱</div>
                                    <div>
                                        <span class="metric-label">Next Payment Due</span>
                                        <strong><?= format_currency((float) ($nextPaymentDue['amount'] ?? 0)); ?></strong>
                                        <p><?= $nextPaymentDue !== null ? h(format_date((string) $nextPaymentDue['due_date'])) : 'No upcoming due date'; ?></p>
                                    </div>
                                </article>

                                <article class="metric-card metric-card-purple">
                                    <div class="metric-icon metric-icon-purple">₱</div>
                                    <div>
                                        <span class="metric-label">Remaining Balance</span>
                                        <strong><?= format_currency($remainingBalance); ?></strong>
                                        <p><?= h((string) $installmentsRemaining); ?> installments remaining</p>
                                    </div>
                                </article>
                            </div>

                            <p class="financial-note">
                                Total Annual Fee: <?= format_currency((float) ($student['total_annual_fee'] ?? 0)); ?> &mdash; This includes tuition, books, lab fees, and extracurricular activities.
                            </p>
                        </section>

                        <section class="dashboard-card" id="installment-schedule">
                            <div class="section-heading section-heading-stack">
                                <div>
                                    <h2>Installment Schedule</h2>
                                </div>

                                <div class="table-toolbar">
                                    <div class="filter-button-group" aria-label="Installment schedule filters">
                                        <button type="button" class="chip-button is-active" data-payment-filter="all">All</button>
                                        <button type="button" class="chip-button" data-payment-filter="paid">Paid</button>
                                        <button type="button" class="chip-button" data-payment-filter="pending">Pending</button>
                                        <button type="button" class="chip-button" data-payment-filter="upcoming">Upcoming</button>
                                    </div>
                                    <button type="button" class="button button-outline button-sm" data-export-table>Export</button>
                                </div>
                            </div>

                            <div class="table-wrapper">
                                <table id="installment-table" class="data-table">
                                    <thead>
                                        <tr>
                                            <th>Installment</th>
                                            <th>Amount</th>
                                            <th>Due Date</th>
                                            <th>Payment Date</th>
                                            <th>Status</th>
                                            <th>Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($payments as $payment): ?>
                                            <tr data-status="<?= h((string) $payment['status']); ?>">
                                                <td><?= h((string) $payment['installment_label']); ?></td>
                                                <td><?= format_currency((float) $payment['amount']); ?></td>
                                                <td><?= h(format_date((string) $payment['due_date'])); ?></td>
                                                <td><?= h(format_date((string) ($payment['payment_date'] ?? ''))); ?></td>
                                                <td>
                                                    <span class="status-badge status-badge-<?= h((string) $payment['status']); ?>">
                                                        <?= h(ucfirst((string) $payment['status'])); ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <?php if ($payment['status'] === 'paid'): ?>
                                                        <button type="button" class="table-action-link receipt-trigger" <?= receipt_attributes($payment, $student); ?>>
                                                            View Receipt
                                                        </button>
                                                    <?php elseif ($payment['status'] === 'pending'): ?>
                                                        <a href="#payment-method-card" class="table-action-link">Pay Now</a>
                                                    <?php else: ?>
                                                        <span class="table-action-muted">Not Available</span>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </section>

                        <section class="dashboard-card" id="attendance-records">
                            <div class="section-heading">
                                <h2>Recent Attendance Records</h2>
                                <a href="#attendance-records" class="section-link">View Full Report</a>
                            </div>

                            <div class="attendance-list">
                                <?php if ($attendanceRecords !== []): ?>
                                    <?php foreach ($attendanceRecords as $record): ?>
                                        <div class="attendance-row">
                                            <span><?= h(format_date((string) $record['date'])); ?></span>
                                            <span class="status-badge status-badge-<?= $record['status'] === 'present' ? 'paid' : 'absent'; ?>">
                                                <?= h(ucfirst((string) $record['status'])); ?>
                                            </span>
                                        </div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <p class="empty-copy">No attendance records are available yet.</p>
                                <?php endif; ?>
                            </div>
                        </section>
                    </section>

                    <aside class="dashboard-sidebar">
                        <section class="dashboard-card quick-actions-card">
                            <div class="section-heading">
                                <h2>Quick Actions</h2>
                            </div>

                            <div class="quick-actions-list">
                                <a href="#installment-schedule" class="quick-action-button">Make Payment</a>

                                <?php if ($latestPaidReceipt !== null): ?>
                                    <button type="button" class="quick-action-button receipt-trigger" <?= receipt_attributes($latestPaidReceipt, $student); ?>>
                                        Download Receipt
                                    </button>
                                <?php else: ?>
                                    <button type="button" class="quick-action-button" disabled>Download Receipt</button>
                                <?php endif; ?>

                                <a href="#installment-schedule" class="quick-action-button">View All Invoices</a>
                                <a href="mailto:support@agapeacademy.edu" class="quick-action-button">Contact Support</a>
                            </div>

                            <div class="payment-method-card" id="payment-method-card">
                                <div class="payment-method-header">
                                    <span>Payment Method</span>
                                    <span class="primary-badge">Primary</span>
                                </div>
                                <strong>Visa &#8226;&#8226;&#8226;&#8226; 4532</strong>
                                <p>Stored for recurring tuition payments.</p>
                            </div>
                        </section>
                    </aside>
                </div>
            <?php else: ?>
                <section class="dashboard-card empty-state-card">
                    <h2>No student profile linked</h2>
                    <p>Your guardian account is active, but there is no student record connected yet.</p>
                </section>
            <?php endif; ?>
        </main>
    </div>

    <?php include __DIR__ . '/includes/receipt_modal.php'; ?>
    <script src="<?= h(app_url('assets/js/main.js')); ?>"></script>
</body>
</html>
