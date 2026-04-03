<?php

if (session_status() === PHP_SESSION_NONE) {
    session_name('AGAPE_ADMIN_SESSION');
    session_start();
}

require_once dirname(__DIR__, 2) . '/db/config.php';

function admin_base_url(): string
{
    static $baseUrl = null;

    if ($baseUrl !== null) {
        return $baseUrl;
    }

    $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    $position = strpos($scriptName, '/admin/');

    if ($position === false) {
        $baseUrl = '/admin';
        return $baseUrl;
    }

    $baseUrl = substr($scriptName, 0, $position) . '/admin';
    return $baseUrl;
}

function admin_url(string $path = ''): string
{
    $trimmedPath = ltrim($path, '/');

    if ($trimmedPath === '') {
        return admin_base_url();
    }

    return admin_base_url() . '/' . $trimmedPath;
}

function admin_redirect(string $path): void
{
    header('Location: ' . $path);
    exit;
}

function admin_is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function admin_set_flash(string $key, string $message): void
{
    $_SESSION['admin_flash'][$key] = $message;
}

function admin_get_flash(string $key): ?string
{
    if (!isset($_SESSION['admin_flash'][$key])) {
        return null;
    }

    $message = (string) $_SESSION['admin_flash'][$key];
    unset($_SESSION['admin_flash'][$key]);

    return $message;
}

function admin_login(array $admin): void
{
    session_regenerate_id(true);
    $_SESSION['admin_logged_in'] = true;
    $_SESSION['admin_id'] = (int) $admin['id'];
    $_SESSION['admin_name'] = trim(($admin['first_name'] ?? '') . ' ' . ($admin['last_name'] ?? ''));
    $_SESSION['admin_role'] = (string) ($admin['role'] ?? 'admin');
}

function admin_logout(): void
{
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], (bool) $params['secure'], (bool) $params['httponly']);
    }

    session_destroy();
    session_name('AGAPE_ADMIN_SESSION');
    session_start();
}

function admin_current_user(): ?array
{
    if (empty($_SESSION['admin_logged_in']) || empty($_SESSION['admin_id'])) {
        return null;
    }

    $statement = db()->prepare('SELECT * FROM admins WHERE id = :id AND status = :status LIMIT 1');
    $statement->execute([
        'id' => (int) $_SESSION['admin_id'],
        'status' => 'active',
    ]);
    $admin = $statement->fetch();

    if ($admin === false) {
        $_SESSION = [];
        return null;
    }

    return $admin;
}

function admin_full_name(array $admin): string
{
    return trim(($admin['first_name'] ?? '') . ' ' . ($admin['last_name'] ?? ''));
}

function admin_greeting(): string
{
    return (int) date('G') < 12 ? 'Good Morning' : 'Good Afternoon';
}

function admin_today_label(): string
{
    return (new DateTimeImmutable('today'))->format('l, F j, Y');
}

function admin_currency(float $amount): string
{
    return "\u{20B1}" . number_format($amount, 2);
}

function admin_dash(): string
{
    return "\u{2014}";
}

function admin_format_date(?string $date, string $format = 'M d, Y'): string
{
    if ($date === null || $date === '') {
        return admin_dash();
    }

    return (new DateTimeImmutable($date))->format($format);
}

function admin_grade_options(): array
{
    return array_map(static fn (int $grade): string => 'Grade ' . $grade, range(1, 12));
}

function admin_academic_year_default(): string
{
    $currentYear = (int) date('Y');
    return $currentYear . '-' . ($currentYear + 1);
}

function admin_settings(): array
{
    static $settings = null;

    if ($settings !== null) {
        return $settings;
    }

    $settings = [];
    $statement = db()->query('SELECT setting_key, setting_value FROM school_settings');

    foreach ($statement->fetchAll() as $row) {
        $settings[$row['setting_key']] = $row['setting_value'];
    }

    return $settings;
}

function admin_setting(string $key, string $default = ''): string
{
    $settings = admin_settings();
    return isset($settings[$key]) && $settings[$key] !== null && $settings[$key] !== '' ? (string) $settings[$key] : $default;
}

function admin_save_setting(string $key, ?string $value): void
{
    $statement = db()->prepare(
        'INSERT INTO school_settings (setting_key, setting_value)
         VALUES (:setting_key, :setting_value)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
    );
    $statement->execute([
        'setting_key' => $key,
        'setting_value' => $value,
    ]);
}

function admin_current_academic_year(): string
{
    return admin_setting('current_academic_year', admin_academic_year_default());
}

function admin_payment_plan_label(?string $plan): string
{
    return match ($plan) {
        'full' => 'Full Payment',
        '2_installments' => '2 Installments',
        '6_installments' => '6 Installments',
        '12_installments' => '12 Installments',
        default => 'Not Set',
    };
}

function admin_student_status_label(?string $status): string
{
    return match ($status) {
        'inactive' => 'Inactive',
        'probationary' => 'Probationary',
        'waitlisted' => 'Waitlisted',
        default => 'Enrolled',
    };
}

function admin_student_status_class(?string $status): string
{
    return match ($status) {
        'inactive' => 'is-gray',
        'probationary' => 'is-orange',
        'waitlisted' => 'is-red',
        default => 'is-green',
    };
}

function admin_upload_image(array $file, string $prefix = 'upload'): ?string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Upload failed.');
    }

    $mimeType = mime_content_type((string) $file['tmp_name']);
    $allowedMimes = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    if (!isset($allowedMimes[$mimeType])) {
        throw new RuntimeException('Only JPG, PNG, and WEBP files are allowed.');
    }

    $extension = $allowedMimes[$mimeType];
    $uploadDirectory = project_path('assets/uploads');

    if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0775, true) && !is_dir($uploadDirectory)) {
        throw new RuntimeException('Upload directory could not be created.');
    }

    $filename = strtolower($prefix) . '_' . bin2hex(random_bytes(6)) . '.' . $extension;
    $destination = $uploadDirectory . DIRECTORY_SEPARATOR . $filename;

    if (!move_uploaded_file((string) $file['tmp_name'], $destination)) {
        throw new RuntimeException('Upload could not be saved.');
    }

    return 'assets/uploads/' . $filename;
}

function admin_csv_headers(string $filename): void
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
}

function admin_json_response(array $payload, int $statusCode = 200): void
{
    http_response_code($statusCode);
    header('Content-Type: application/json');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}



