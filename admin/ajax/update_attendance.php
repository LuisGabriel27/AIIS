<?php

require_once __DIR__ . '/../includes/auth_check.php';

if (!admin_is_post()) {
    admin_json_response(['success' => false, 'message' => 'Invalid request method.'], 405);
}

$payload = json_decode((string) file_get_contents('php://input'), true);
$studentId = isset($payload['student_id']) ? (int) $payload['student_id'] : 0;
$date = trim((string) ($payload['date'] ?? ''));
$status = trim((string) ($payload['status'] ?? ''));

if ($studentId <= 0 || $date === '' || !in_array($status, ['present', 'absent'], true)) {
    admin_json_response(['success' => false, 'message' => 'Invalid attendance payload.'], 422);
}

$checkStatement = db()->prepare('SELECT id FROM attendance WHERE student_id = :student_id AND date = :attendance_date LIMIT 1');
$checkStatement->execute([
    'student_id' => $studentId,
    'attendance_date' => $date,
]);
$existingRecord = $checkStatement->fetch();
$markedBy = admin_full_name($adminUser);

if ($existingRecord !== false) {
    $updateStatement = db()->prepare('UPDATE attendance SET status = :status, marked_by = :marked_by WHERE id = :id');
    $updateStatement->execute([
        'status' => $status,
        'marked_by' => $markedBy,
        'id' => (int) $existingRecord['id'],
    ]);
} else {
    $insertStatement = db()->prepare('INSERT INTO attendance (student_id, date, status, marked_by) VALUES (:student_id, :attendance_date, :status, :marked_by)');
    $insertStatement->execute([
        'student_id' => $studentId,
        'attendance_date' => $date,
        'status' => $status,
        'marked_by' => $markedBy,
    ]);
}

admin_json_response([
    'success' => true,
    'status' => $status,
    'status_label' => ucfirst($status),
    'status_class' => $status === 'present' ? 'is-green' : 'is-red',
    'marked_by' => $markedBy,
]);
