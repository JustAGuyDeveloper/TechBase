<?php
require_once __DIR__ . '/../config.php';
requireLogin();
$u = currentUser();

$a = ['brand' => '', 'model' => '', 'category' => CATEGORIES[0],
      'purchase_date' => date('Y-m-d'), 'warranty_months' => 12, 'store' => ''];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf();
    [$data, $errors] = validateApplianceInput($_POST);
    $a = array_merge($a, $data);

    if (!$errors) {
        $end = calcWarrantyEnd($data['purchase_date'], $data['warranty_months']);
        $pdo->prepare('INSERT INTO appliances
            (user_id, brand, model, category, purchase_date, warranty_months, warranty_end_date, store)
            VALUES (?,?,?,?,?,?,?,?)')
            ->execute([$u['id'], $data['brand'], $data['model'], $data['category'],
                       $data['purchase_date'], $data['warranty_months'], $end, $data['store'] ?: null]);
        setFlash('success', 'Техника добавлена. Гарантия действует до ' . date('d.m.Y', strtotime($end)) . '.');
        redirect(BASE_URL . '/appliances/view.php?id=' . $pdo->lastInsertId());
    }
}

$pageTitle   = 'Добавление техники';
$formAction  = BASE_URL . '/appliances/add.php';
$submitLabel = 'Добавить';
require __DIR__ . '/../header.php';
require __DIR__ . '/_form.php';
require __DIR__ . '/../footer.php';