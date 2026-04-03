<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Manila');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

const DB_HOST = '127.0.0.1';
const DB_NAME = 'agape_guardian_portal';
const DB_USER = 'root';
const DB_PASS = '';
const REMEMBER_COOKIE_NAME = 'agape_guardian_remember';
const REMEMBER_COOKIE_LIFETIME = 2592000;

function db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';

    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    return $pdo;
}

function project_path(string $path = ''): string
{
    $root = dirname(__DIR__);

    if ($path === '') {
        return $root;
    }

    return $root . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $path);
}

function app_base_url(): string
{
    static $baseUrl = null;

    if ($baseUrl !== null) {
        return $baseUrl;
    }

    $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');

    if (preg_match('#^(.*)/(auth|db|includes)/[^/]+$#', $scriptName, $matches)) {
        $baseUrl = $matches[1];
    } else {
        $baseUrl = preg_replace('#/[^/]+$#', '', $scriptName) ?: '';
    }

    if ($baseUrl === '/') {
        $baseUrl = '';
    }

    return $baseUrl;
}

function app_url(string $path = ''): string
{
    $trimmedPath = ltrim($path, '/');

    if ($trimmedPath === '') {
        return app_base_url() ?: '/';
    }

    return (app_base_url() === '' ? '' : app_base_url()) . '/' . $trimmedPath;
}

function redirect(string $path): void
{
    header('Location: ' . $path);
    exit;
}

function h(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function set_flash(string $key, string $message): void
{
    $_SESSION['flash'][$key] = $message;
}

function get_flash(string $key): ?string
{
    if (!isset($_SESSION['flash'][$key])) {
        return null;
    }

    $message = $_SESSION['flash'][$key];
    unset($_SESSION['flash'][$key]);

    return $message;
}

function format_currency(float $amount): string
{
    return '₱' . number_format($amount, 2);
}

function format_date(?string $date, string $format = 'M d, Y'): string
{
    if ($date === null || $date === '') {
        return '—';
    }

    return (new DateTimeImmutable($date))->format($format);
}

function initials(?string $firstName, ?string $lastName): string
{
    $first = $firstName !== null && $firstName !== '' ? strtoupper($firstName[0]) : '';
    $last = $lastName !== null && $lastName !== '' ? strtoupper($lastName[0]) : '';

    return trim($first . $last) !== '' ? $first . $last : 'GP';
}

function guardian_full_name(array $guardian): string
{
    return trim(($guardian['first_name'] ?? '') . ' ' . ($guardian['last_name'] ?? ''));
}

function old(string $key, string $default = ''): string
{
    return h((string) ($_POST[$key] ?? $default));
}

function is_post_request(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function clear_remember_cookie(): void
{
    setcookie(REMEMBER_COOKIE_NAME, '', [
        'expires' => time() - 3600,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    ]);

    unset($_COOKIE[REMEMBER_COOKIE_NAME]);
}

function clear_remember_me(?int $guardianId = null): void
{
    $token = $_COOKIE[REMEMBER_COOKIE_NAME] ?? null;

    if ($guardianId !== null) {
        $statement = db()->prepare('UPDATE guardians SET remember_token = NULL WHERE id = :id');
        $statement->execute(['id' => $guardianId]);
    } elseif ($token !== null) {
        $statement = db()->prepare('UPDATE guardians SET remember_token = NULL WHERE remember_token = :token');
        $statement->execute(['token' => $token]);
    }

    clear_remember_cookie();
}

function set_remember_me(int $guardianId): void
{
    $token = bin2hex(random_bytes(32));

    $statement = db()->prepare('UPDATE guardians SET remember_token = :token WHERE id = :id');
    $statement->execute([
        'token' => $token,
        'id' => $guardianId,
    ]);

    setcookie(REMEMBER_COOKIE_NAME, $token, [
        'expires' => time() + REMEMBER_COOKIE_LIFETIME,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    ]);
}

function login_guardian(array $guardian, bool $remember = false): void
{
    session_regenerate_id(true);
    $_SESSION['guardian_id'] = (int) $guardian['id'];

    if ($remember) {
        set_remember_me((int) $guardian['id']);
        return;
    }

    clear_remember_me((int) $guardian['id']);
}

function attempt_remember_login(): void
{
    if (isset($_SESSION['guardian_id'])) {
        return;
    }

    $token = $_COOKIE[REMEMBER_COOKIE_NAME] ?? null;

    if ($token === null || $token === '') {
        return;
    }

    $statement = db()->prepare('SELECT * FROM guardians WHERE remember_token = :token LIMIT 1');
    $statement->execute(['token' => $token]);
    $guardian = $statement->fetch();

    if ($guardian === false) {
        clear_remember_me();
        return;
    }

    $_SESSION['guardian_id'] = (int) $guardian['id'];
}

function current_guardian(): ?array
{
    attempt_remember_login();

    if (!isset($_SESSION['guardian_id'])) {
        return null;
    }

    $statement = db()->prepare('SELECT * FROM guardians WHERE id = :id LIMIT 1');
    $statement->execute(['id' => (int) $_SESSION['guardian_id']]);
    $guardian = $statement->fetch();

    if ($guardian === false) {
        unset($_SESSION['guardian_id']);
        clear_remember_me();
        return null;
    }

    return $guardian;
}

function require_auth(): array
{
    $guardian = current_guardian();

    if ($guardian === null) {
        redirect(app_url('auth/login.php'));
    }

    return $guardian;
}

function logout_guardian(): void
{
    $guardianId = isset($_SESSION['guardian_id']) ? (int) $_SESSION['guardian_id'] : null;

    clear_remember_me($guardianId);
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], (bool) $params['secure'], (bool) $params['httponly']);
    }

    session_destroy();
    session_start();
}

function distribute_amount(float $amount, int $parts): array
{
    if ($parts <= 0) {
        return [];
    }

    $totalCents = (int) round($amount * 100);
    $base = intdiv($totalCents, $parts);
    $remainder = $totalCents % $parts;
    $chunks = [];

    for ($index = 0; $index < $parts; $index++) {
        $chunks[] = ($base + ($index < $remainder ? 1 : 0)) / 100;
    }

    return $chunks;
}

function first_monthly_due_date(): DateTimeImmutable
{
    $today = new DateTimeImmutable('today');
    $dueDate = $today->setDate((int) $today->format('Y'), (int) $today->format('m'), 5);

    if ((int) $today->format('j') >= 5) {
        $dueDate = $dueDate->modify('+1 month');
    }

    return $dueDate;
}

function build_payment_schedule(float $totalAnnualFee, string $paymentPlan, float $downPayment, string $paymentMethod): array
{
    $today = new DateTimeImmutable('today');

    if ($paymentPlan === 'full') {
        return [[
            'installment_label' => 'Full Payment',
            'amount' => round($totalAnnualFee, 2),
            'due_date' => $today->format('Y-m-d'),
            'payment_date' => null,
            'status' => 'pending',
            'payment_method' => $paymentMethod,
            'transaction_id' => null,
            'receipt_number' => null,
        ]];
    }

    $schedule = [[
        'installment_label' => 'Down Payment',
        'amount' => round($downPayment, 2),
        'due_date' => $today->format('Y-m-d'),
        'payment_date' => null,
        'status' => 'pending',
        'payment_method' => $paymentMethod,
        'transaction_id' => null,
        'receipt_number' => null,
    ]];

    $installmentRows = match ($paymentPlan) {
        '2_installments' => 1,
        '6_installments' => 5,
        '12_installments' => 11,
        default => 0,
    };

    $remainingBalance = max($totalAnnualFee - $downPayment, 0);
    $installmentAmounts = distribute_amount($remainingBalance, $installmentRows);
    $baseDueDate = first_monthly_due_date();

    foreach ($installmentAmounts as $index => $installmentAmount) {
        $schedule[] = [
            'installment_label' => 'Installment ' . ($index + 1),
            'amount' => $installmentAmount,
            'due_date' => $baseDueDate->modify('+' . $index . ' month')->format('Y-m-d'),
            'payment_date' => null,
            'status' => 'upcoming',
            'payment_method' => $paymentMethod,
            'transaction_id' => null,
            'receipt_number' => null,
        ];
    }

    return $schedule;
}
