<?php
require_once __DIR__ . '/../config.php';
requireLogin();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect(BASE_URL . '/index.php');
checkCsrf();

$u   = currentUser();
$aid = (int)($_POST['appliance_id'] ?? 0);
$back = BASE_URL . '/appliances/view.php?id=' . $aid;

$st = $pdo->prepare('SELECT id FROM appliances WHERE id=? AND user_id=?');
$st->execute([$aid, $u['id']]);
if (!$st->fetch()) {
    setFlash('danger', 'Техника не найдена или нет прав.');
    redirect(BASE_URL . '/index.php');
}

$f = $_FILES['receipt'] ?? null;
if (!$f || $f['error'] !== UPLOAD_ERR_OK) {
    $msg = match ($f['error'] ?? UPLOAD_ERR_NO_FILE) {
        UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Файл слишком большой (проверьте также upload_max_filesize в php.ini).',
        UPLOAD_ERR_PARTIAL => 'Файл загружен частично, повторите.',
        UPLOAD_ERR_NO_FILE => 'Выберите файл.',
        default => 'Ошибка загрузки файла.',
    };
    setFlash('danger', $msg);
    redirect($back);
}
if ($f['size'] > MAX_FILE_SIZE) {
    setFlash('danger', 'Файл больше 10 МБ.');
    redirect($back);
}

$mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
if (!isset(ALLOWED_MIME[$mime])) {
    setFlash('danger', 'Допустимы только PDF, JPG, PNG.');
    redirect($back);
}

$ext  = ALLOWED_MIME[$mime];
$name = date('Ymd_His') . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
if (!is_dir(UPLOAD_DIR)) mkdir(UPLOAD_DIR, 0777, true);

if (!move_uploaded_file($f['tmp_name'], UPLOAD_DIR . '/' . $name)) {
    setFlash('danger', 'Не удалось сохранить файл на сервере.');
    redirect($back);
}

$pdo->prepare('INSERT INTO receipts (appliance_id, file_path, original_name, file_type, file_size) VALUES (?,?,?,?,?)')
    ->execute([$aid, 'uploads/' . $name, basename($f['name']), $mime, (int)$f['size']]);
$rid = (int)$pdo->lastInsertId(); // ← ИСПРАВЛЕНО: метод со скобками

// --- OCR сразу при загрузке ---
$ocr = runReceiptOcr(UPLOAD_DIR . '/' . $name, $mime);
saveOcrResult($pdo, $rid, $ocr);

$msg = 'Чек загружен.';
if ($ocr['status'] === 'done') {
    setFlash('success', $msg . ' Текст распознан, данные переданы администратору.');
} elseif ($ocr['status'] === 'unsupported') {
    setFlash('success', $msg . ' PDF сохранён без распознавания (OCR — для JPG/PNG).');
} else {
    setFlash('warning', $msg . ' Распознавание сейчас недоступно — администратор может повторить его позже.');
}
redirect($back);