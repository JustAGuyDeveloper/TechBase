<?php
require_once __DIR__ . '/config.php';
requireLogin();
$u = currentUser();

// Статистика по статусам (через VIEW warranty_status)
$counts = ['активна' => 0, 'истекает' => 0, 'истекла' => 0];
$st = $pdo->prepare("SELECT w.status, COUNT(*) c
                     FROM appliances a JOIN warranty_status w ON w.appliance_id = a.id
                     WHERE a.user_id = ? GROUP BY w.status");
$st->execute([$u['id']]);
foreach ($st as $r) $counts[$r['status']] = (int)$r['c'];
$total = array_sum($counts);

// Блок «Скоро истекает гарантия»
$st = $pdo->prepare("SELECT a.id, a.brand, a.model, w.days_left
                     FROM appliances a JOIN warranty_status w ON w.appliance_id = a.id
                     WHERE a.user_id = ? AND w.status = 'истекает'
                     ORDER BY w.days_left ASC LIMIT 5");
$st->execute([$u['id']]);
$expiring = $st->fetchAll();

// Фильтр по статусу и сортировка (значения — только из белых списков)
$status  = $_GET['status'] ?? '';
$sort    = $_GET['sort'] ?? 'end_asc';
$sortMap = [
    'end_asc'       => 'w.days_left ASC',
    'end_desc'      => 'w.days_left DESC',
    'purchase_desc' => 'a.purchase_date DESC',
    'brand_asc'     => 'a.brand ASC',
];
$where  = 'a.user_id = ?';
$params = [$u['id']];
if (array_key_exists($status, $counts)) { $where .= ' AND w.status = ?'; $params[] = $status; }
$order = $sortMap[$sort] ?? $sortMap['end_asc'];

$st = $pdo->prepare("SELECT a.*, w.status, w.days_left,
                        (SELECT COUNT(*) FROM receipts r WHERE r.appliance_id = a.id) AS receipts_count
                     FROM appliances a JOIN warranty_status w ON w.appliance_id = a.id
                     WHERE $where ORDER BY $order");
$st->execute($params);
$items = $st->fetchAll();

$pageTitle = 'Личный кабинет';
require __DIR__ . '/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <h1 class="h3 mb-0">Личный кабинет</h1>
    <a class="btn btn-primary" href="<?= BASE_URL ?>/appliances/add.php">+ Добавить технику</a>
</div>

<div class="row g-3 mb-4">
    <?php foreach ([
        ['Всего единиц', $total, 'primary'],
        ['Активна', $counts['активна'], 'success'],
        ['Истекает (≤ ' . EXPIRING_DAYS . ' дн.)', $counts['истекает'], 'warning'],
        ['Истекла', $counts['истекла'], 'danger'],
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

<?php if ($expiring): ?>
    <div class="alert alert-warning">
        <h2 class="h6 mb-2">⚠ Скоро истекает гарантия</h2>
        <ul class="mb-0">
            <?php foreach ($expiring as $x): ?>
                <li>
                    <a href="<?= BASE_URL ?>/appliances/view.php?id=<?= (int)$x['id'] ?>"><?= e($x['brand'] . ' ' . $x['model']) ?></a>
                    — осталось <b><?= (int)$x['days_left'] ?></b> дн.
                </li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<form class="row g-2 align-items-end mb-3" method="get">
    <div class="col-auto">
        <label class="form-label small mb-0">Статус гарантии</label>
        <select name="status" class="form-select form-select-sm">
            <option value="">Все</option>
            <?php foreach (['активна', 'истекает', 'истекла'] as $s): ?>
                <option value="<?= $s ?>" <?= $status === $s ? 'selected' : '' ?>><?= $s ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-auto">
        <label class="form-label small mb-0">Сортировка</label>
        <select name="sort" class="form-select form-select-sm">
            <?php foreach ([
                'end_asc' => 'Сначала истекающие', 'end_desc' => 'Позже истекающие',
                'purchase_desc' => 'Новые покупки', 'brand_asc' => 'Бренд А–Я',
            ] as $k => $t): ?>
                <option value="<?= $k ?>" <?= $sort === $k ? 'selected' : '' ?>><?= $t ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-auto">
        <button class="btn btn-sm btn-outline-primary">Применить</button>
        <a class="btn btn-sm btn-outline-secondary" href="<?= BASE_URL ?>/index.php">Сброс</a>
    </div>
</form>

<?php if (!$items): ?>
    <div class="alert alert-info">
        Записей нет. <a href="<?= BASE_URL ?>/appliances/add.php">Добавьте первую единицу техники</a>.
    </div>
<?php else: ?>
    <div class="table-responsive card">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Бренд / модель</th><th>Категория</th><th>Покупка</th><th>Гар., мес.</th>
                    <th>Окончание</th><th>Статус</th><th>Чеки</th><th class="text-end">Действия</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($items as $r): $meta = statusMeta($r['status']); ?>
                <tr class="<?= $meta['row'] ?>">
                    <td><b><?= e($r['brand']) ?></b> <?= e($r['model']) ?></td>
                    <td><?= e($r['category']) ?></td>
                    <td><?= date('d.m.Y', strtotime($r['purchase_date'])) ?></td>
                    <td><?= (int)$r['warranty_months'] ?></td>
                    <td><?= date('d.m.Y', strtotime($r['warranty_end_date'])) ?></td>
                    <td>
                        <span class="badge <?= $meta['badge'] ?>"><?= e($r['status']) ?></span>
                        <div class="small text-muted">
                            <?= (int)$r['days_left'] < 0
                                ? abs((int)$r['days_left']) . ' дн. назад'
                                : 'осталось ' . (int)$r['days_left'] . ' дн.' ?>
                        </div>
                    </td>
                    <td>📄 <?= (int)$r['receipts_count'] ?></td>
                    <td class="text-end text-nowrap">
                        <a class="btn btn-sm btn-outline-primary" href="<?= BASE_URL ?>/appliances/view.php?id=<?= (int)$r['id'] ?>">Открыть</a>
                        <a class="btn btn-sm btn-outline-secondary" href="<?= BASE_URL ?>/appliances/edit.php?id=<?= (int)$r['id'] ?>">Изм.</a>
                        <form method="post" action="<?= BASE_URL ?>/appliances/delete.php" class="d-inline"
                              data-confirm="Удалить «<?= e($r['brand'] . ' ' . $r['model']) ?>» вместе с чеками?">
                            <?= csrfField() ?>
                            <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                            <button class="btn btn-sm btn-outline-danger">Удал.</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
<?php require __DIR__ . '/footer.php'; ?>