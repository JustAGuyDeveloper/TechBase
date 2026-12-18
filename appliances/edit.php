<?php
require_once __DIR__ . '/../config.php';
requireLogin();
$u = currentUser();

$id = (int)($_POST['id'] ?? $_GET['id'] ?? 0);
// Пользователь редактирует только свою технику
$st = $pdo->prepare('SELECT * FROM appliances WHERE id=? AND user_id=?');
$st->execute([$id, $u['id']]);
$a = $st->fetch();
if (!$a) {
    setFlash('danger', 'Запись не найдена или принадлежит другому пользователю.');
    redirect(BASE_URL . '/index.php');
}

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf();
    [$data, $errors] = validateApplianceInput($_POST);
    $a = array_merge($a, $data);

    if (!$errors) {
        $end = calcWarrantyEnd($data['purchase_date'], $data['warranty_months']);
        $pdo->prepare('UPDATE appliances SET brand=?, model=?, category=?, purchase_date=?,
                       warranty_months=?, warranty_end_date=?, store=? WHERE id=? AND user_id=?')
            ->execute([$data['brand'], $data['model'], $data['category'], $data['purchase_date'],
                       $data['warranty_months'], $end, $data['store'] ?: null, $id, $u['id']]);
        setFlash('success', 'Запись обновлена. Новая дата окончания гарантии: ' . date('d.m.Y', strtotime($end)) . '.');
        redirect(BASE_URL . '/appliances/view.php?id=' . $id);
    }
}

$pageTitle   = 'Редактирование техники';
$formAction  = BASE_URL . '/appliances/edit.php';
$submitLabel = 'Сохранить';
require __DIR__ . '/../header.php';
require __DIR__ . '/_form.php';
require __DIR__ . '/../footer.php';