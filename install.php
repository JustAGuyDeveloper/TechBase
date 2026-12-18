<?php
// Одноразовый скрипт установки: создаёт БД, таблицы, VIEW, папку uploads,
// администратора (admin/admin123), демо-пользователя (user/user123) и демо-технику.
// Безопасно запускать повторно. ПОСЛЕ УСТАНОВКИ УДАЛИТЕ ЭТОТ ФАЙЛ.
declare(strict_types=1);

$DB_HOST = '127.0.0.1';
$DB_NAME = 'appliance_warranty';
$DB_USER = 'root';
$DB_PASS = ''; // в XAMPP по умолчанию пароля у root нет

$log = [];
try {
    // 1. Выполняем SQL-дамп (создаст БД, таблицы и представление)
    $pdo = new PDO("mysql:host=$DB_HOST;charset=utf8mb4", $DB_USER, $DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

    $sqlFile = __DIR__ . '/database.sql';
    if (!is_file($sqlFile)) {
        throw new RuntimeException('Рядом с install.php не найден database.sql');
    }
    $sql = str_replace("\r\n", "\n", file_get_contents($sqlFile));
    $sql = preg_replace('/^\s*--.*$/m', '', $sql); // убираем комментарии
    foreach (explode(";\n", $sql) as $stmt) {
        $stmt = trim($stmt);
        if ($stmt !== '') $pdo->exec($stmt);
    }
    $log[] = 'База данных, таблицы users / appliances / receipts и представление warranty_status готовы.';

    // 2. Переподключаемся к созданной БД
    $pdo = new PDO("mysql:host=$DB_HOST;dbname=$DB_NAME;charset=utf8mb4", $DB_USER, $DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);

    // 3. Папка для чеков + защита от прямого доступа
    if (!is_dir(__DIR__ . '/uploads')) mkdir(__DIR__ . '/uploads', 0777, true);
    if (!is_file(__DIR__ . '/uploads/.htaccess')) {
        file_put_contents(__DIR__ . '/uploads/.htaccess', "Require all denied\nphp_flag engine off\n");
    }
    $log[] = 'Папка uploads/ создана и защищена.';

    // 4. Учётные записи
    $mkUser = function (string $login, string $email, string $pass, string $role) use ($pdo, &$log): int {
        $st = $pdo->prepare('SELECT id FROM users WHERE username=? OR email=?');
        $st->execute([$login, $email]);
        if ($id = $st->fetchColumn()) {
            $log[] = "Пользователь «$login» уже существует — пропущен.";
            return (int)$id;
        }
        $pdo->prepare('INSERT INTO users (username,email,password_hash,role) VALUES (?,?,?,?)')
            ->execute([$login, $email, password_hash($pass, PASSWORD_DEFAULT), $role]);
        $log[] = "Создан пользователь «$login» (пароль: $pass, роль: $role).";
        return (int)$pdo->lastInsertId();
    };
    $mkUser('admin', 'admin@example.com', 'admin123', 'Администратор');
    $demoId = $mkUser('user', 'user@example.com', 'user123', 'Пользователь');

    // 5. Демо-техника с тремя статусами гарантии
    $st = $pdo->prepare('SELECT COUNT(*) FROM appliances WHERE user_id=?');
    $st->execute([$demoId]);
    if ((int)$st->fetchColumn() === 0) {
        $demo = [ // [бренд, модель, категория, сдвиг окончания гарантии в днях, месяцев, магазин]
            ['LG',      'NeoCool X5',   'Холодильник',        300, 24, 'М.Видео'],
            ['Samsung', 'EcoBubble 6',  'Стиральная машина',   15, 12, 'DNS'],
            ['Sony',    'Bravia KD-55', 'Телевизор',          -20, 12, 'Ситилинк'],
        ];
        $ins = $pdo->prepare('INSERT INTO appliances
            (user_id,brand,model,category,purchase_date,warranty_months,warranty_end_date,store)
            VALUES (?,?,?,?,?,?,?,?)');
        foreach ($demo as [$b, $m, $c, $shift, $months, $store]) {
            $end      = date('Y-m-d', strtotime(($shift >= 0 ? '+' : '') . $shift . ' days'));
            $purchase = (new DateTime($end))->modify("-$months months")->format('Y-m-d');
            $ins->execute([$demoId, $b, $m, $c, $purchase, $months, $end, $store]);
        }
        $log[] = 'Добавлены 3 демо-записи техники: «активна», «истекает», «истекла».';
    }
    $ok = true;
} catch (Throwable $e) {
    $ok = false;
    $error = $e->getMessage();
}
?>
<!doctype html>
<html lang="ru">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Установка проекта</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<div class="container py-5" style="max-width:720px">
    <h1 class="h3 mb-4">Установка: учёт бытовой техники</h1>
    <?php if ($ok): ?>
        <div class="alert alert-success">Установка завершена успешно!</div>
        <ul class="list-group mb-4">
            <?php foreach ($log as $l): ?><li class="list-group-item"><?= htmlspecialchars($l) ?></li><?php endforeach; ?>
        </ul>
        <table class="table table-bordered bg-white">
            <thead class="table-light"><tr><th>Роль</th><th>Логин</th><th>Пароль</th></tr></thead>
            <tbody>
                <tr><td>Администратор</td><td><b>admin</b></td><td><b>admin123</b></td></tr>
                <tr><td>Пользователь (с демо-данными)</td><td><b>user</b></td><td><b>user123</b></td></tr>
            </tbody>
        </table>
        <a class="btn btn-primary" href="index.php">Открыть сайт</a>
        <a class="btn btn-outline-primary" href="login.php">Страница входа</a>
        <div class="alert alert-warning mt-4 mb-0">В целях безопасности удалите файл <b>install.php</b> после установки.</div>
    <?php else: ?>
        <div class="alert alert-danger"><b>Ошибка:</b> <?= htmlspecialchars($error) ?></div>
        <p>Проверьте, что в XAMPP запущены <b>Apache</b> и <b>MySQL</b>, и повторите попытку.</p>
    <?php endif; ?>
</div>
</body>
</html>