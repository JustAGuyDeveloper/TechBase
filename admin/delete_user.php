<?php
require_once __DIR__ . '/../config.php';
requireAdmin();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect(BASE_URL . '/admin/index.php');
checkCsrf();

$me = currentUser();
$id = (int)($_POST['id'] ?? 0);

if ($id === (int)$me['id']) {
    setFlash('danger', 'Нельзя удалить самого себя.');
    redirect(BASE_URL . '/admin/index.php');
}

$st = $pdo->prepare('SELECT r.id, r.file_path FROM receipts r
                     JOIN appliances a ON a.id = r.appliance_id WHERE a.user_id=?');
$st->execute([$id]);
$files = $st->fetchAll();

$pdo->prepare('DELETE FROM users WHERE id=?')->execute([$id]); // CASCADE: appliances → receipts → receipt_ocr
foreach ($files as $f) removeReceiptFiles($f['file_path'], (int)$f['id']);

setFlash('success', 'Пользователь, его техника и чеки удалены.');
redirect(BASE_URL . '/admin/index.php');