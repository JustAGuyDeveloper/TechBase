<?php
require_once __DIR__ . '/../config.php';
requireLogin();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect(BASE_URL . '/index.php');
checkCsrf();

$u  = currentUser();
$id = (int)($_POST['id'] ?? 0);

$st = $pdo->prepare('SELECT r.id, r.file_path, r.appliance_id, a.user_id
                     FROM receipts r JOIN appliances a ON a.id = r.appliance_id WHERE r.id=?');
$st->execute([$id]);
$r = $st->fetch();

if (!$r || (int)$r['user_id'] !== (int)$u['id']) {
    setFlash('danger', 'Чек не найден или нет прав.');
    redirect(BASE_URL . '/index.php');
}

$pdo->prepare('DELETE FROM receipts WHERE id=?')->execute([$id]); // receipt_ocr удалится каскадно
removeReceiptFiles($r['file_path'], $id);

setFlash('success', 'Чек удалён.');
redirect(BASE_URL . '/appliances/view.php?id=' . (int)$r['appliance_id']);