<?php
require_once __DIR__ . '/../config.php';
requireLogin();
$u = currentUser();

$id = (int)($_GET['id'] ?? 0);
$st = $pdo->prepare('SELECT r.*, a.user_id FROM receipts r
                     JOIN appliances a ON a.id = r.appliance_id WHERE r.id=?');
$st->execute([$id]);
$r = $st->fetch();

if (!$r || ((int)$r['user_id'] !== (int)$u['id'] && !isAdmin())) {
    http_response_code(403);
    die('Нет доступа к этому чеку.');
}

$file = UPLOAD_DIR . '/' . basename($r['file_path']);
if (!is_file($file)) {
    http_response_code(404);
    die('Файл не найден на диске.');
}

$mode = ($_GET['mode'] ?? 'view') === 'download' ? 'attachment' : 'inline';

header('Content-Type: ' . $r['file_type']);
header('Content-Length: ' . filesize($file));
header('Content-Disposition: ' . $mode . '; filename="receipt.' . basename($file, '') . '"; filename*=UTF-8\'\'' . rawurlencode($r['original_name']));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=0');
readfile($file);
exit;