<?php
require_once __DIR__ . '/../config.php';
requireLogin();
$u = currentUser();

$id = (int)($_GET['id'] ?? 0);
$st = $pdo->prepare('SELECT * FROM appliances WHERE id=?');
$st->execute([$id]);
$a = $st->fetch();
if (!$a || ((int)$a['user_id'] !== (int)$u['id'] && !isAdmin())) {
    setFlash('danger', 'Запись не найдена или нет прав доступа.');
    redirect(BASE_URL . '/index.php');
}

$isOwner = (int)$a['user_id'] === (int)$u['id'];
$w = warrantyInfo($a['warranty_end_date']);

$st = $pdo->prepare('SELECT r.*, o.status AS ocr_status, o.brand AS o_brand, o.model AS o_model,
                            o.store AS o_store, o.warranty_months AS o_wm
                     FROM receipts r LEFT JOIN receipt_ocr o ON o.receipt_id = r.id
                     WHERE r.appliance_id=? ORDER BY r.uploaded_at DESC');
$st->execute([$id]);
$receipts = $st->fetchAll();

$ownerName = '';
if (!$isOwner) {
    $st = $pdo->prepare('SELECT username FROM users WHERE id=?');
    $st->execute([$a['user_id']]);
    $ownerName = (string)$st->fetchColumn();
}

$pageTitle = $a['brand'] . ' ' . $a['model'];
require __DIR__ . '/../header.php';
?>
<a class="btn btn-outline-secondary btn-sm mb-3" href="<?= BASE_URL ?>/index.php">← К списку</a>

<div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <span class="fw-bold"><?= e($a['brand'] . ' ' . $a['model']) ?></span>
        <span class="badge <?= $w['badge'] ?>"><?= e($w['status']) ?></span>
    </div>
    <div class="card-body">
        <div class="row">
            <dl class="col-md-6">
                <dt>Категория</dt><dd><?= e($a['category']) ?></dd>
                <dt>Дата покупки</dt><dd><?= date('d.m.Y', strtotime($a['purchase_date'])) ?></dd>
                <dt>Магазин</dt><dd><?= e($a['store'] ?: '—') ?></dd>
                <?php if ($ownerName): ?><dt>Владелец</dt><dd><?= e($ownerName) ?></dd><?php endif; ?>
            </dl>
            <dl class="col-md-6">
                <dt>Гарантия</dt><dd><?= (int)$a['warranty_months'] ?> мес.</dd>
                <dt>Окончание гарантии</dt>
                <dd><b><?= date('d.m.Y', strtotime($a['warranty_end_date'])) ?></b>
                    <span class="text-muted small">(<?= e(statusText($w['status'], $w['days_left'])) ?>)</span></dd>
                <dt>Добавлено</dt><dd><?= date('d.m.Y H:i', strtotime($a['created_at'])) ?></dd>
            </dl>
        </div>
        <?php if ($isOwner): ?>
            <a class="btn btn-outline-secondary btn-sm" href="<?= BASE_URL ?>/appliances/edit.php?id=<?= $id ?>">Редактировать</a>
            <form method="post" action="<?= BASE_URL ?>/appliances/delete.php" class="d-inline"
                  data-confirm="Удалить технику и все её чеки?">
                <?= csrfField() ?><input type="hidden" name="id" value="<?= $id ?>">
                <button class="btn btn-outline-danger btn-sm">Удалить</button>
            </form>
        <?php endif; ?>
        <?php if (isAdmin()): ?>
            <a class="btn btn-outline-primary btn-sm" href="<?= BASE_URL ?>/admin/receipts.php">Чеки и OCR (админ)</a>
        <?php endif; ?>
    </div>
</div>

<h2 class="h5">Электронные чеки (<?= count($receipts) ?>)</h2>

<?php if ($receipts): ?>
    <div class="table-responsive card mb-3">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light"><tr><th></th><th>Файл</th><th>Тип</th><th>Размер</th><th>Загружен</th><th class="text-end">Действия</th></tr></thead>
            <tbody>
            <?php foreach ($receipts as $r): $isPdf = $r['file_type'] === 'application/pdf'; ?>
                <tr>
                    <td style="width:64px">
                        <?php if (!$isPdf): ?>
                            <a target="_blank" href="<?= BASE_URL ?>/receipts/serve.php?id=<?= (int)$r['id'] ?>&mode=view">
                                <img class="receipt-thumb" loading="lazy" alt="Чек"
                                     src="<?= BASE_URL ?>/receipts/serve.php?id=<?= (int)$r['id'] ?>&mode=thumb">
                            </a>
                        <?php else: ?><span class="pdf-mini">PDF</span><?php endif; ?>
                    </td>
                    <td>
                        📄 <a target="_blank" href="<?= BASE_URL ?>/receipts/serve.php?id=<?= (int)$r['id'] ?>&mode=view"><?= e($r['original_name']) ?></a>
                        <?php if (isAdmin()): $om = ocrStatusMeta($r['ocr_status']); ?>
                            <div class="small mt-1">
                                <span class="badge <?= $om['badge'] ?>"><?= $om['label'] ?></span>
                                <?php if ($r['ocr_status'] === 'done'): ?>
                                    <span class="text-muted"><?= e(implode(' · ', array_filter([
                                        $r['o_brand'], $r['o_model'], $r['o_store'],
                                        $r['o_wm'] ? $r['o_wm'] . ' мес.' : null]))) ?></span>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </td>
                    <td><span class="badge bg-secondary"><?= e(strtoupper(explode('/', $r['file_type'])[1] ?? $r['file_type'])) ?></span></td>
                    <td><?= formatBytes((int)$r['file_size']) ?></td>
                    <td><?= date('d.m.Y H:i', strtotime($r['uploaded_at'])) ?></td>
                    <td class="text-end text-nowrap">
                        <a class="btn btn-sm btn-outline-primary" href="<?= BASE_URL ?>/receipts/serve.php?id=<?= (int)$r['id'] ?>&mode=download">Скачать</a>
                        <?php if ($isOwner): ?>
                            <form method="post" action="<?= BASE_URL ?>/receipts/delete.php" class="d-inline" data-confirm="Удалить этот чек?">
                                <?= csrfField() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                                <button class="btn btn-sm btn-outline-danger">Удалить</button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php else: ?>
    <p class="text-muted">Чеки ещё не загружены.</p>
<?php endif; ?>

<?php if ($isOwner): ?>
    <div class="card"><div class="card-body">
        <h3 class="h6">Загрузить чек (PDF, JPG, PNG — до 10 МБ)</h3>
        <p class="small text-muted mb-2">Изображения JPG/PNG автоматически распознаются: бренд, модель, магазин и срок гарантии увидит администратор.</p>
        <form method="post" action="<?= BASE_URL ?>/receipts/upload.php" enctype="multipart/form-data" class="row g-2 align-items-center">
            <?= csrfField() ?>
            <input type="hidden" name="appliance_id" value="<?= $id ?>">
            <input type="hidden" name="MAX_FILE_SIZE" value="<?= MAX_FILE_SIZE ?>">
            <div class="col-md-7">
                <input type="file" id="receipt-file" name="receipt" class="form-control"
                       accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" required>
            </div>
            <div class="col-auto"><button class="btn btn-primary">Загрузить</button></div>
        </form>
    </div></div>
<?php endif; ?>
<?php require __DIR__ . '/../footer.php'; ?>