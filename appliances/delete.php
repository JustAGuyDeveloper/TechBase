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

// Сначала запоминаем файлы чеков (метаданные удалит каскад ON DELETE CASCADE)
$st = $pdo->prepare('SELECT file_path FROM receipts WHERE appliance_id=?');
$st->execute([$id]);
$paths = $st->fetchAll(PDO::FETCH_COLUMN);

$pdo->prepare('DELETE FROM appliances WHERE id=? AND user_id=?')->execute([$id, $u['id']]);

foreach ($paths as $p) @unlink(__DIR__ . '/../' . $p); // удаляем файлы с диска

setFlash('success', 'Техника и её чеки удалены.');
redirect(BASE_URL . '/index.php');