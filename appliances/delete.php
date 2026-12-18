<?php
require_once __DIR__ . '/../config.php';
requireLogin();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect(BASE_URL . '/index.php');
checkCsrf();

$u  = currentUser();
$id = (int)($_POST['id'] ?? 0);

$st = $pdo->prepare('SELECT id FROM appliances WHERE id=? AND user_id=?');
$st->execute([$id, $u['id']]);
if (!$st->fetch()) {
    setFlash('danger', 'Запись не найдена или нет прав.');
    redirect(BASE_URL . '/index.php');
}

$st = $pdo->prepare('SELECT id, file_path FROM receipts WHERE appliance_id=?');
$st->execute([$id]);
$files = $st->fetchAll();

$pdo->prepare('DELETE FROM appliances WHERE id=? AND user_id=?')->execute([$id, $u['id']]);

foreach ($files as $f) removeReceiptFiles($f['file_path'], (int)$f['id']);

setFlash('success', 'Техника и её чеки удалены.');
redirect(BASE_URL . '/index.php');