<?php
require_once __DIR__ . '/../config.php';
requireAdmin();

$q       = trim($_GET['q'] ?? '');
$fStore  = $_GET['store'] ?? '';
$fStatus = $_GET['status'] ?? '';

$where = []; $params = [];
if ($q !== '') {
    $where[] = '(r.original_name LIKE ? OR u.username LIKE ? OR a.brand LIKE ? OR a.model LIKE ? OR o.brand LIKE ? OR o.model LIKE ?)';
    $like = "%$q%";
    array_push($params, $like, $like, $like, $like, $like, $like);
}
if ($fStore !== '') {
    if ($fStore === '__none') $where[] = "(o.store IS NULL OR o.store = '')";
    else { $where[] = 'o.store = ?'; $params[] = $fStore; }
}
if ($fStatus !== '') {
    if ($fStatus === 'pending') $where[] = "(o.status IS NULL OR o.status = 'pending')";
    else { $where[] = 'o.status = ?'; $params[] = $fStatus; }
}

$sql = 'SELECT r.*, a.id AS aid, a.brand AS a_brand, a.model AS a_model, u.username, u.id AS uid,
               o.status AS ocr_status, o.raw_text, o.brand AS o_brand, o.model AS o_model,
               o.store AS o_store, o.warranty_months AS o_wm, o.engine, o.error, o.processed_at
        FROM receipts r
        JOIN appliances a ON a.id = r.appliance_id
        JOIN users u ON u.id = a.user_id
        LEFT JOIN receipt_ocr o ON o.receipt_id = r.id';
if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);
$sql .= ' ORDER BY r.uploaded_at DESC';
$st = $pdo->prepare($sql);
$st->execute($params);
$rows = $st->fetchAll();

$statTotal   = (int)$pdo->query('SELECT COUNT(*) FROM receipts')->fetchColumn();
$statDone    = (int)$pdo->query("SELECT COUNT(*) FROM receipt_ocr WHERE status='done'")->fetchColumn();
$statProblem = $statTotal - $statDone;
$statStore   = (int)$pdo->query("SELECT COUNT(*) FROM receipt_ocr WHERE status='done' AND store IS NOT NULL AND store<>''")->fetchColumn();

$qs  = $_SERVER['QUERY_STRING'] ?? '';
$jsData = [];
foreach ($rows as $r) {
    $jsData[(int)$r['id']] = [
        'id' => (int)$r['id'],
        'img' => BASE_URL . '/receipts/serve.php?id=' . (int)$r['id'] . '&mode=view',
        'download' => BASE_URL . '/receipts/serve.php?id=' . (int)$r['id'] . '&mode=download',
        'isImage' => $r['file_type'] !== 'application/pdf',
        'name' => $r['original_name'], 'owner' => $r['username'],
        'appliance' => $r['a_brand'] . ' ' . $r['a_model'],
        'uploaded' => date('d.m.Y H:i', strtotime($r['uploaded_at'])),
        'size' => formatBytes((int)$r['file_size']),
        'status' => $r['ocr_status'] ?? 'pending',
        'brand' => $r['o_brand'], 'model' => $r['o_model'], 'store' => $r['o_store'],
        'wm' => $r['o_wm'] !== null ? (int)$r['o_wm'] : null,
        'engine' => $r['engine'], 'error' => $r['error'],
        'processed' => $r['processed_at'] ? date('d.m.Y H:i', strtotime($r['processed_at'])) : null,
        'text' => $r['raw_text'] ?? '',
    ];
}

$pageTitle = 'Чеки и OCR';
require __DIR__ . '/../header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <h1 class="h3 mb-0">Чеки и распознавание</h1>
    <a class="btn btn-outline-secondary btn-sm" href="?<?= e($qs) ?>">⟳ Обновить</a>
</div>

<div class="row g-3 mb-4">
    <?php foreach ([
        ['Всего чеков', $statTotal, 'primary'],
        ['Распознано', $statDone, 'success'],
        ['Требуют внимания', $statProblem, 'warning'],
        ['Магазин определён', $statStore, 'info'],
    ] as [$t, $v, $c]): ?>
        <div class="col-6 col-md-3">
            <div class="card stat-card border-start border-4 border-<?= $c ?>">
                <div class="card-body py-3">
                    <div class="text-muted small"><?= $t ?></div>
                    <div class="display-6"><?= $v ?></div>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<form class="row g-2 align-items-end mb-4" method="get">
    <div class="col-md-4">
        <label class="form-label small mb-0">Поиск</label>
        <input name="q" class="form-control form-control-sm" value="<?= e($q) ?>"
               placeholder="Файл, пользователь, бренд, модель…">
    </div>
    <div class="col-md-3">
        <label class="form-label small mb-0">Магазин (по OCR)</label>
        <select name="store" class="form-select form-select-sm">
            <option value="">Все</option>
            <?php foreach (['DNS', 'М.Видео', 'Эльдорадо', 'Ситилинк', 'Технопарк', 'Ozon', 'Wildberries'] as $s): ?>
                <option value="<?= e($s) ?>" <?= $fStore === $s ? 'selected' : '' ?>><?= e($s) ?></option>
            <?php endforeach; ?>
            <option value="__none" <?= $fStore === '__none' ? 'selected' : '' ?>>Не определён</option>
        </select>
    </div>
    <div class="col-md-3">
        <label class="form-label small mb-0">Статус OCR</label>
        <select name="status" class="form-select form-select-sm">
            <option value="">Все</option>
            <?php foreach (['done' => 'Распознан', 'failed' => 'Ошибка OCR', 'unsupported' => 'PDF · без OCR', 'pending' => 'Ожидает OCR'] as $k => $t): ?>
                <option value="<?= $k ?>" <?= $fStatus === $k ? 'selected' : '' ?>><?= $t ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-auto">
        <button class="btn btn-sm btn-outline-primary">Применить</button>
        <a class="btn btn-sm btn-outline-secondary" href="<?= BASE_URL ?>/admin/receipts.php">Сброс</a>
    </div>
</form>

<?php if (!$rows): ?>
    <div class="alert alert-info">Чеков нет. Загрузите чек из карточки техники под пользователем — он сразу появится здесь с предпросмотром и распознанным текстом.</div>
<?php else: ?>
<div class="row g-3">
    <?php foreach ($rows as $r):
        $id = (int)$r['id'];
        $isPdf = $r['file_type'] === 'application/pdf';
        $om = ocrStatusMeta($r['ocr_status']);
        $canApply = $r['ocr_status'] === 'done' && ($r['o_brand'] || $r['o_model'] || $r['o_store'] || $r['o_wm']);
    ?>
    <div class="col-md-6 col-xl-4">
        <div class="card receipt-card h-100">
            <div class="receipt-preview" data-ocr-open="<?= $id ?>" title="Открыть предпросмотр и текст">
                <?php if (!$isPdf): ?>
                    <img loading="lazy" alt="Чек" src="<?= BASE_URL ?>/receipts/serve.php?id=<?= $id ?>&mode=thumb">
                <?php else: ?>
                    <div class="pdf-placeholder">📄<span>PDF · откроется в браузере</span></div>
                <?php endif; ?>
                <span class="badge <?= storeBadgeClass($r['o_store']) ?> preview-store"><?= e($r['o_store'] ?: 'магазин ?') ?></span>
                <span class="badge <?= $om['badge'] ?> preview-status"><?= $om['label'] ?></span>
            </div>
            <div class="card-body">
                <div class="small text-muted mb-2">
                    👤 <?= e($r['username']) ?> ·
                    <a href="<?= BASE_URL ?>/admin/user.php?id=<?= (int)$r['uid'] ?>"><?= e($r['a_brand'] . ' ' . $r['a_model']) ?></a>
                    · <?= date('d.m.Y H:i', strtotime($r['uploaded_at'])) ?>
                </div>
                <div class="ocr-fields">
                    <div class="k">Бренд</div><div class="v <?= $r['o_brand'] ? '' : 'empty' ?>"><?= e($r['o_brand'] ?: '—') ?></div>
                    <div class="k">Модель</div><div class="v <?= $r['o_model'] ? '' : 'empty' ?>"><?= e($r['o_model'] ?: '—') ?></div>
                    <div class="k">Магазин</div><div class="v <?= $r['o_store'] ? '' : 'empty' ?>"><?= e($r['o_store'] ?: '—') ?></div>
                    <div class="k">Гарантия</div><div class="v <?= $r['o_wm'] ? '' : 'empty' ?>"><?= $r['o_wm'] ? (int)$r['o_wm'] . ' мес.' : '—' ?></div>
                </div>
                <div class="d-flex gap-1 flex-wrap mt-3">
                    <button class="btn btn-sm btn-primary" data-ocr-open="<?= $id ?>">Предпросмотр + текст</button>
                    <form method="post" action="<?= BASE_URL ?>/admin/ocr_action.php" class="d-inline">
                        <?= csrfField() ?>
                        <input type="hidden" name="receipt_id" value="<?= $id ?>">
                        <input type="hidden" name="action" value="reocr">
                        <input type="hidden" name="qs" value="<?= e($qs) ?>">
                        <button class="btn btn-sm btn-outline-secondary" title="Распознать заново" <?= $isPdf ? 'disabled' : '' ?>>↻</button>
                    </form>
                    <form method="post" action="<?= BASE_URL ?>/admin/ocr_action.php" class="d-inline"
                          data-confirm="Применить распознанные данные к записи техники «<?= e($r['a_brand'] . ' ' . $r['a_model']) ?>»?">
                        <?= csrfField() ?>
                        <input type="hidden" name="receipt_id" value="<?= $id ?>">
                        <input type="hidden" name="action" value="apply">
                        <input type="hidden" name="qs" value="<?= e($qs) ?>">
                        <button class="btn btn-sm btn-outline-success" title="Применить к технике" <?= $canApply ? '' : 'disabled' ?>>✓</button>
                    </form>
                    <a class="btn btn-sm btn-outline-secondary" title="Скачать"
                       href="<?= BASE_URL ?>/receipts/serve.php?id=<?= $id ?>&mode=download">⬇</a>
                </div>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- Модальное окно: большая картинка + распознанный текст -->
<div class="modal fade" id="ocrModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="ocrModalTitle">Чек</h5>
                <span class="badge ms-2" id="ocrModalStatus"></span>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-lg-6">
                        <div class="modal-preview-wrap">
                            <img id="ocrModalImg" class="img-fluid" alt="Чек">
                        </div>
                        <div id="ocrModalPdf" class="pdf-placeholder d-none">📄<span><a id="ocrModalPdfLink" target="_blank" href="#">Открыть PDF в новой вкладке</a></span></div>
                        <div class="small text-muted mt-2" id="ocrModalMeta"></div>
                    </div>
                    <div class="col-lg-6">
                        <h6>Извлечённые данные</h6>
                        <div class="ocr-fields mb-3" id="ocrModalFields"></div>
                        <div class="alert alert-danger py-2 small d-none" id="ocrModalError"></div>
                        <h6>Распознанный текст <span class="text-muted small" id="ocrModalEngine"></span></h6>
                        <pre class="ocr-text" id="ocrModalText"></pre>
                    </div>
                </div>
            </div>
            <div class="modal-footer flex-wrap">
                <form method="post" action="<?= BASE_URL ?>/admin/ocr_action.php" id="ocrModalReocrForm">
                    <?= csrfField() ?>
                    <input type="hidden" name="receipt_id" value="">
                    <input type="hidden" name="action" value="reocr">
                    <input type="hidden" name="qs" value="">
                    <button class="btn btn-outline-secondary" id="ocrModalReocrBtn">↻ Распознать заново</button>
                </form>
                <form method="post" action="<?= BASE_URL ?>/admin/ocr_action.php" id="ocrModalApplyForm"
                      data-confirm="Применить распознанные данные к записи техники?">
                    <?= csrfField() ?>
                    <input type="hidden" name="receipt_id" value="">
                    <input type="hidden" name="action" value="apply">
                    <input type="hidden" name="qs" value="">
                    <button class="btn btn-success" id="ocrModalApplyBtn">✓ Применить к технике</button>
                </form>
                <a id="ocrModalDownload" class="btn btn-outline-primary" href="#">⬇ Скачать</a>
            </div>
        </div>
    </div>
</div>

<script>
const OCR_DATA = <?= json_encode($jsData, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
</script>
<?php require __DIR__ . '/../footer.php'; ?>