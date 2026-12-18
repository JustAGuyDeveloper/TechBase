<?php
require_once __DIR__ . '/../config.php';
requireAdmin();

$id = (int)($_GET['id'] ?? 0);
$st = $pdo->prepare('SELECT * FROM users WHERE id=?');
$st->execute([$id]);
$usr = $st->fetch();
if (!$usr) {
    setFlash('danger', 'Пользователь не найден.');
    redirect(BASE_URL . '/admin/index.php');
}

$st = $pdo->prepare("SELECT a.*, w.status, w.days_left,
        (SELECT COUNT(*) FROM receipts r WHERE r.appliance_id = a.id) AS receipts_count
    FROM appliances a JOIN warranty_status w ON w.appliance_id = a.id
    WHERE a.user_id = ? ORDER BY w.days_left ASC");
$st->execute([$id]);
$items = $st->fetchAll();

$pageTitle = 'Техника пользователя ' . $usr['username'];
require __DIR__ . '/../header.php';
?>
<a class="btn btn-outline-secondary btn-sm mb-3" href="<?= BASE_URL ?>/admin/index.php">← К пользователям</a>
<h1 class="h4 mb-1">Техника пользователя «<?= e($usr['username']) ?>»</h1>
<p class="text-muted small"><?= e($usr['email']) ?> · роль: <?= e($usr['role']) ?> · зарегистрирован <?= date('d.m.Y', strtotime($usr['created_at'])) ?></p>

<?php if (!$items): ?>
    <div class="alert alert-info">У пользователя пока нет техники.</div>
<?php else: ?>
    <div class="table-responsive card">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr><th>Бренд / модель</th><th>Категория</th><th>Покупка</th><th>Окончание</th><th>Статус</th><th>Чеки</th><th class="text-end"></th></tr>
            </thead>
            <tbody>
            <?php foreach ($items as $r): $meta = statusMeta($r['status']); ?>
                <tr class="<?= $meta['row'] ?>">
                    <td><b><?= e($r['brand']) ?></b> <?= e($r['model']) ?></td>
                    <td><?= e($r['category']) ?></td>
                    <td><?= date('d.m.Y', strtotime($r['purchase_date'])) ?></td>
                    <td><?= date('d.m.Y', strtotime($r['warranty_end_date'])) ?></td>
                    <td><span class="badge <?= $meta['badge'] ?>"><?= e($r['status']) ?></span></td>
                    <td>📄 <?= (int)$r['receipts_count'] ?></td>
                    <td class="text-end">
                        <a class="btn btn-sm btn-outline-primary" href="<?= BASE_URL ?>/appliances/view.php?id=<?= (int)$r['id'] ?>">Открыть</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
<?php require __DIR__ . '/../footer.php'; ?>