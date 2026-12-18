<?php
require_once __DIR__ . '/../config.php';
requireAdmin();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect(BASE_URL . '/admin/receipts.php');
checkCsrf();

$id     = (int)($_POST['receipt_id'] ?? 0);
$action = $_POST['action'] ?? '';

// Возврат с сохранением фильтров
parse_str($_POST['qs'] ?? '', $qarr);
$keep = array_intersect_key($qarr, array_flip(['q', 'store', 'status']));
$back = BASE_URL . '/admin/receipts.php' . ($keep ? '?' . http_build_query($keep) : '');

$st = $pdo->prepare('SELECT r.*, a.id AS aid, a.purchase_date, a.brand AS a_brand, a.model AS a_model
                     FROM receipts r JOIN appliances a ON a.id = r.appliance_id WHERE r.id=?');
$st->execute([$id]);
$r = $st->fetch();
if (!$r) {
    setFlash('danger', 'Чек не найден.');
    redirect($back);
}

if ($action === 'reocr') {
    $res = runReceiptOcr(UPLOAD_DIR . '/' . basename($r['file_path']), $r['file_type']);
    saveOcrResult($pdo, $id, $res);
    if ($res['status'] === 'done') {
        $fields = implode(' · ', array_filter([$res['brand'], $res['model'], $res['store'],
            $res['warranty_months'] ? $res['warranty_months'] . ' мес.' : null]));
        setFlash('success', 'Распознано: ' . ($fields ?: 'текст получен, поля не найдены'));
    } elseif ($res['status'] === 'unsupported') {
        setFlash('warning', $res['error']);
    } else {
        setFlash('danger', 'OCR: ' . $res['error']);
    }
} elseif ($action === 'apply') {
    $st = $pdo->prepare('SELECT * FROM receipt_ocr WHERE receipt_id=?');
    $st->execute([$id]);
    $o = $st->fetch();
    if (!$o || $o['status'] !== 'done') {
        setFlash('danger', 'Нет распознанных данных для применения.');
        redirect($back);
    }
    $sets = []; $args = []; $applied = [];
    if ($o['brand']) { $sets[] = 'brand=?'; $args[] = $o['brand']; $applied[] = 'бренд «' . $o['brand'] . '»'; }
    if ($o['model']) { $sets[] = 'model=?'; $args[] = $o['model']; $applied[] = 'модель «' . $o['model'] . '»'; }
    if ($o['store']) { $sets[] = 'store=?'; $args[] = $o['store']; $applied[] = 'магазин «' . $o['store'] . '»'; }
    if ($o['warranty_months']) {
        $wm  = (int)$o['warranty_months'];
        $end = calcWarrantyEnd($r['purchase_date'], $wm);
        $sets[] = 'warranty_months=?'; $args[] = $wm;
        $sets[] = 'warranty_end_date=?'; $args[] = $end;
        $applied[] = 'гарантия ' . $wm . ' мес. (до ' . date('d.m.Y', strtotime($end)) . ')';
    }
    if ($sets) {
        $args[] = (int)$r['aid'];
        $pdo->prepare('UPDATE appliances SET ' . implode(',', $sets) . ' WHERE id=?')->execute($args);
        setFlash('success', 'Применено к технике: ' . implode(', ', $applied) . '.');
    } else {
        setFlash('warning', 'В результате OCR нет заполненных полей.');
    }
}
redirect($back);