<?php
declare(strict_types=1);

session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
session_start();

// --- Настройки БД (XAMPP: root без пароля) ---
const DB_HOST = '127.0.0.1';
const DB_NAME = 'appliance_warranty';
const DB_USER = 'root';
const DB_PASS = '';

// --- Настройки приложения ---
const EXPIRING_DAYS = 30;
const MAX_FILE_SIZE = 10 * 1024 * 1024;
const UPLOAD_DIR    = __DIR__ . '/uploads';
const ALLOWED_MIME  = [
    'application/pdf' => 'pdf',
    'image/jpeg'      => 'jpg',
    'image/png'       => 'png',
];
const CATEGORIES = [
    'Холодильник', 'Стиральная машина', 'Телевизор', 'Микроволновая печь',
    'Пылесос', 'Посудомоечная машина', 'Кондиционер', 'Электрочайник', 'Другое',
];

// --- OCR (распознавание чеков) ---
const OCR_ENABLED   = true;
const OCR_PYTHON    = 'python'; // 'py' или полный путь к python.exe; '' — вызывать Tesseract напрямую
const OCR_TESSERACT = 'C:\\Program Files\\Tesseract-OCR\\tesseract.exe';
const OCR_LANG      = 'rus+eng';

require_once __DIR__ . '/ocr/ocr_service.php';

// --- Базовый URL проекта (определяется автоматически) ---
$script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
if (preg_match('~^(.*?)/(appliances|receipts|admin)/[^/]*$~', $script, $m)) {
    $base = $m[1];
} else {
    $base = rtrim(dirname($script), '/');
}
define('BASE_URL', $base === '/' ? '' : $base);

// --- Подключение к MySQL через PDO ---
try {
    $pdo = new PDO(
        'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
        DB_USER, DB_PASS,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );
} catch (PDOException $e) {
    die('Нет подключения к MySQL (' . htmlspecialchars($e->getMessage()) . '). '
      . 'Запустите MySQL в XAMPP и откройте <a href="' . BASE_URL . '/install.php">install.php</a>.');
}

// ================= Общие функции =================

function e(?string $v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function redirect(string $url) { header('Location: ' . $url); exit; }

function setFlash(string $type, string $msg): void { $_SESSION['flash'] = ['type' => $type, 'msg' => $msg]; }
function getFlash(): ?array { $f = $_SESSION['flash'] ?? null; unset($_SESSION['flash']); return $f; }

function csrfToken(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function csrfField(): string { return '<input type="hidden" name="csrf" value="' . e(csrfToken()) . '">'; }
function checkCsrf(): void {
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
        setFlash('danger', 'Неверный токен формы. Повторите действие.');
        redirect(BASE_URL . '/index.php');
    }
}

function currentUser(): ?array {
    global $pdo;
    static $u = null, $loaded = false;
    if (!$loaded) {
        $loaded = true;
        if (!empty($_SESSION['user_id'])) {
            $st = $pdo->prepare('SELECT id, username, email, role, created_at FROM users WHERE id=?');
            $st->execute([$_SESSION['user_id']]);
            $u = $st->fetch() ?: null;
        }
    }
    return $u;
}
function isLoggedIn(): bool { return currentUser() !== null; }
function isAdmin(): bool    { return (currentUser()['role'] ?? '') === 'admin'; }

function requireLogin(): void {
    if (!isLoggedIn()) {
        setFlash('warning', 'Сначала войдите в систему.');
        redirect(BASE_URL . '/login.php');
    }
}
function requireAdmin(): void {
    requireLogin();
    if (!isAdmin()) {
        setFlash('danger', 'Доступ разрешён только администратору.');
        redirect(BASE_URL . '/index.php');
    }
}

// ================= Гарантия =================

function calcWarrantyEnd(string $purchaseDate, int $months): string {
    return (new DateTime($purchaseDate))->modify("+$months months")->format('Y-m-d');
}

function statusMeta(string $s): array {
    return [
        'активна'  => ['row' => 'table-success', 'badge' => 'bg-success'],
        'истекает' => ['row' => 'table-warning', 'badge' => 'bg-warning text-dark'],
        'истекла'  => ['row' => 'table-danger',  'badge' => 'bg-danger'],
    ][$s] ?? ['row' => '', 'badge' => 'bg-secondary'];
}

function warrantyInfo(string $endDate): array {
    $days = (int)(new DateTime('today'))->diff(new DateTime($endDate))->format('%r%a');
    if ($days < 0)                  $status = 'истекла';
    elseif ($days <= EXPIRING_DAYS) $status = 'истекает';
    else                            $status = 'активна';
    return ['status' => $status, 'days_left' => $days] + statusMeta($status);
}

function statusText(string $status, int $days): string {
    if ($status === 'истекла')  return 'истекла ' . abs($days) . ' дн. назад';
    if ($status === 'истекает') return 'истекает через ' . $days . ' дн.';
    return 'активна, осталось ' . $days . ' дн.';
}

function formatBytes(int $b): string {
    if ($b >= 1048576) return round($b / 1048576, 2) . ' МБ';
    if ($b >= 1024)    return round($b / 1024, 1) . ' КБ';
    return $b . ' Б';
}

// ================= OCR / чеки: вспомогательные =================

function ocrStatusMeta(?string $s): array {
    return [
        'done'        => ['label' => 'Распознан',      'badge' => 'bg-success'],
        'failed'      => ['label' => 'Ошибка OCR',     'badge' => 'bg-danger'],
        'unsupported' => ['label' => 'PDF · без OCR',  'badge' => 'bg-secondary'],
        'pending'     => ['label' => 'Ожидает OCR',    'badge' => 'bg-warning text-dark'],
    ][$s ?? 'pending'] ?? ['label' => 'Ожидает OCR', 'badge' => 'bg-warning text-dark'];
}

function storeBadgeClass(?string $s): string {
    $s = mb_strtolower((string)$s, 'UTF-8');
    if (str_contains($s, 'dns') || str_contains($s, 'днс')) return 'store-dns';
    if (str_contains($s, 'видео') || str_contains($s, 'mvideo')) return 'store-mvideo';
    if (str_contains($s, 'эльдорадо') || str_contains($s, 'эльдорадо') || str_contains($s, 'eldorado')) return 'store-eldorado';
    return 'bg-secondary';
}

function receiptThumbPath(int $id): string { return UPLOAD_DIR . '/thumbs/thumb_' . $id . '.jpg'; }

function removeReceiptFiles(string $relPath, int $id): void {
    @unlink(__DIR__ . '/' . $relPath);
    @unlink(receiptThumbPath($id));
}

/** Кэш-превью чека (GD). Возвращает путь к миниатюре или null → отдаём оригинал. */
function ensureReceiptThumb(int $id, string $absSrc): ?string {
    $dst = receiptThumbPath($id);
    if (is_file($dst)) return $dst;
    if (!function_exists('imagecreatefromstring')) return null;
    $data = @file_get_contents($absSrc);
    if ($data === false) return null;
    $img = @imagecreatefromstring($data);
    if (!$img) return null;
    $w = imagesx($img); $h = imagesy($img);
    $tw = 480; $th = max(1, (int)round($h * $tw / max(1, $w)));
    $thumb = imagecreatetruecolor($tw, $th);
    imagecopyresampled($thumb, $img, 0, 0, 0, 0, $tw, $th, $w, $h);
    if (!is_dir(dirname($dst))) mkdir(dirname($dst), 0777, true);
    $ok = imagejpeg($thumb, $dst, 85);
    imagedestroy($img); imagedestroy($thumb);
    return $ok ? $dst : null;
}

// ================= Валидация формы техники =================
function validateApplianceInput(array $src): array {
    $d = [
        'brand'           => trim($src['brand'] ?? ''),
        'model'           => trim($src['model'] ?? ''),
        'category'        => trim($src['category'] ?? ''),
        'purchase_date'   => trim($src['purchase_date'] ?? ''),
        'warranty_months' => (int)($src['warranty_months'] ?? 0),
        'store'           => trim($src['store'] ?? ''),
    ];
    $err = [];
    if ($d['brand'] === '' || mb_strlen($d['brand']) > 100) $err['brand'] = 'Укажите бренд (до 100 символов).';
    if ($d['model'] === '' || mb_strlen($d['model']) > 100) $err['model'] = 'Укажите модель (до 100 символов).';
    if (!in_array($d['category'], CATEGORIES, true))        $err['category'] = 'Выберите категорию из списка.';
    $dt = DateTime::createFromFormat('Y-m-d', $d['purchase_date']);
    if (!$dt || $dt->format('Y-m-d') !== $d['purchase_date']) {
        $err['purchase_date'] = 'Укажите корректную дату покупки.';
    } elseif ($dt > new DateTime('today')) {
        $err['purchase_date'] = 'Дата покупки не может быть в будущем.';
    }
    if ($d['warranty_months'] < 1 || $d['warranty_months'] > 120) $err['warranty_months'] = 'Гарантия: от 1 до 120 месяцев.';
    if (mb_strlen($d['store']) > 150) $err['store'] = 'Название магазина слишком длинное.';
    return [$d, $err];
}