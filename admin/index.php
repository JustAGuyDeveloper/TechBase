<?php
require_once __DIR__ . '/../config.php';
requireAdmin();
$me = currentUser();

$stats = [
    'users'      => (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn(),
    'appliances' => (int)$pdo->query('SELECT COUNT(*) FROM appliances')->fetchColumn(),
    'receipts'   => (int)$pdo->query('SELECT COUNT(*) FROM receipts')->fetchColumn(),
    'expired'    => (int)$pdo->query("SELECT COUNT(*) FROM warranty_status WHERE status='истекла'")->fetchColumn(),
];
$ocrDone = (int)$pdo->query("SELECT COUNT(*) FROM receipt_ocr WHERE status='done'")->fetchColumn();
$ocrPct  = $stats['receipts'] > 0 ? (int)round($ocrDone / $stats['receipts'] * 100) : 0;

$users = $pdo->query("SELECT u.*,
    (SELECT COUNT(*) FROM appliances a WHERE a.user_id = u.id) AS appliance_count,
    (SELECT COUNT(*) FROM appliances a JOIN warranty_status w ON w.appliance_id = a.id
      WHERE a.user_id = u.id AND w.status = 'истекла') AS expired_count
    FROM users u ORDER BY u.created_at DESC")->fetchAll();

$pageTitle = 'Админ-панель';
require __DIR__ . '/../header.php';
?>
<h1 class="h3 mb-4">Админ-панель</h1>

<div class="row g-3 mb-4">
    <?php foreach ([
        ['Пользователей', $stats['users'], 'primary'],
        ['Единиц техники', $stats['appliances'], 'info'],
        ['Чеков', $stats['receipts'], 'secondary'],
        ['С истёкшей гарантией', $stats['expired'], 'danger'],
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

<div class="card mb-4">
    <div class="card-body d-flex justify-content-between align-items-center flex-wrap gap-3">
        <div style="min-width:260px">
            <h2 class="h6 mb-1">🧾 Распознавание чеков (OCR)</h2>
            <div class="small text-muted mb-2">Распознано <?= $ocrDone ?> из <?= $stats['receipts'] ?> чеков</div>
            <div class="progress" style="height:8px;max-width:320px">
                <div class="progress-bar bg-success" style="width:<?= $ocrPct ?>%"></div>
            </div>
        </div>
        <a class="btn btn-primary" href="<?= BASE_URL ?>/admin/receipts.php">Чеки и OCR →</a>
    </div>
</div>

<h2 class="h5 mb-3">Пользователи</h2>
<div class="table-responsive card">
    <table class="table table-hover align-middle mb-0">
        <thead class="table-light">
            <tr><th>ID</th><th>Логин</th><th>E-mail</th><th>Роль</th><th>Регистрация</th>
                <th>Техники</th><th>Истекла</th><th class="text-end">Действия</th></tr>
        </thead>
        <tbody>
        <?php foreach ($users as $usr): ?>
            <tr>
                <td><?= (int)$usr['id'] ?></td>
                <td><b><?= e($usr['username']) ?></b></td>
                <td><?= e($usr['email']) ?></td>
                <td><span class="badge <?= $usr['role'] === 'admin' ? 'bg-danger' : 'bg-primary' ?>"><?= e($usr['role']) ?></span></td>
                <td><?= date('d.m.Y H:i', strtotime($usr['created_at'])) ?></td>
                <td><?= (int)$usr['appliance_count'] ?></td>
                <td><?= (int)$usr['expired_count'] ?></td>
                <td class="text-end text-nowrap">
                    <a class="btn btn-sm btn-outline-primary" href="<?= BASE_URL ?>/admin/user.php?id=<?= (int)$usr['id'] ?>">Техника</a>
                    <?php if ((int)$usr['id'] !== (int)$me['id']): ?>
                        <form method="post" action="<?= BASE_URL ?>/admin/delete_user.php" class="d-inline"
                              data-confirm="Удалить пользователя «<?= e($usr['username']) ?>»? Вся его техника и чеки будут удалены каскадно.">
                            <?= csrfField() ?><input type="hidden" name="id" value="<?= (int)$usr['id'] ?>">
                            <button class="btn btn-sm btn-outline-danger">Удалить</button>
                        </form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php require __DIR__ . '/../footer.php'; ?>