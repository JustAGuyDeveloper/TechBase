<?php
// Одноразовый скрипт установки: БД, таблицы (включая receipt_ocr), VIEW, папки,
// админ (admin/admin123), демо-пользователь (user/user123), демо-техника
// и ДЕМО-ЧЕКИ (картинки рисуются через GD и сразу прогоняются через OCR).
// Безопасно запускать повторно — существующие данные не трогаются.
declare(strict_types=1);

require_once __DIR__ . '/ocr/ocr_service.php';

$DB_HOST = '127.0.0.1';
$DB_NAME = 'appliance_warranty';
$DB_USER = 'root';
$DB_PASS = '';

$log = [];

/** Рисуем «бумажный» чек через GD + системный шрифт Windows (кириллица). */
function demoReceiptImage(string $file, array $lines): bool {
    if (!function_exists('imagecreatetruecolor') || !function_exists('imagettftext')) return false;
    $font = 'C:\\Windows\\Fonts\\cour.ttf';
    $bold = 'C:\\Windows\\Fonts\\courbd.ttf';
    if (!is_file($font)) $font = 'C:\\Windows\\Fonts\\arial.ttf';
    if (!is_file($font)) return false;
    if (!is_file($bold)) $bold = $font;
    $w = 640; $lineH = 34; $h = 80 + count($lines) * $lineH + 30;
    $im = imagecreatetruecolor($w, $h);
    imagefill($im, 0, 0, imagecolorallocate($im, 255, 255, 255));
    $black = imagecolorallocate($im, 20, 20, 20);
    $y = 52;
    foreach ($lines as $i => $line) {
        imagettftext($im, $i === 0 ? 24 : 16, 0, 32, $y, $black, $i === 0 ? $bold : $font, $line);
        $y += $lineH;
    }
    imagepng($im, $file);
    imagedestroy($im);
    return true;
}

try {
    // 1. SQL-дамп
    $pdo = new PDO("mysql:host=$DB_HOST;charset=utf8mb4", $DB_USER, $DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $sqlFile = __DIR__ . '/database.sql';
    if (!is_file($sqlFile)) throw new RuntimeException('Рядом с install.php не найден database.sql');
    $sql = str_replace("\r\n", "\n", file_get_contents($sqlFile));
    $sql = preg_replace('/^\s*--.*$/m', '', $sql);
    foreach (explode(";\n", $sql) as $stmt) {
        $stmt = trim($stmt);
        if ($stmt !== '') $pdo->exec($stmt);
    }
    $log[] = 'База, таблицы users / appliances / receipts / receipt_ocr и VIEW warranty_status готовы.';

    $pdo = new PDO("mysql:host=$DB_HOST;dbname=$DB_NAME;charset=utf8mb4", $DB_USER, $DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);

    // 2. Папки загрузок
    foreach ([__DIR__ . '/uploads', __DIR__ . '/uploads/thumbs'] as $d) {
        if (!is_dir($d)) mkdir($d, 0777, true);
    }
    if (!is_file(__DIR__ . '/uploads/.htaccess')) {
        file_put_contents(__DIR__ . '/uploads/.htaccess', "Require all denied\nphp_flag engine off\n");
    }
    $log[] = 'Папки uploads/ и uploads/thumbs/ готовы и защищены.';

    // 3. Учётные записи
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
    $mkUser('admin', 'admin@example.com', 'admin123', 'admin');
    $demoId = $mkUser('user', 'user@example.com', 'user123', 'user');

    // 4. Демо-техника
    $st = $pdo->prepare('SELECT COUNT(*) FROM appliances WHERE user_id=?');
    $st->execute([$demoId]);
    if ((int)$st->fetchColumn() === 0) {
        $demo = [
            ['LG',      'NeoCool X5',   'Холодильник',        300, 24, 'DNS'],
            ['Samsung', 'EcoBubble 6',  'Стиральная машина',   15, 12, 'М.Видео'],
            ['Sony',    'Bravia KD-55', 'Телевизор',          -20, 12, 'Эльдорадо'],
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

    // 5. Демо-чеки (картинки + OCR)
    $st = $pdo->prepare('SELECT COUNT(*) FROM receipts r JOIN appliances a ON a.id=r.appliance_id WHERE a.user_id=?');
    $st->execute([$demoId]);
    if ((int)$st->fetchColumn() === 0) {
        $st = $pdo->prepare('SELECT * FROM appliances WHERE user_id=? ORDER BY id');
        $st->execute([$demoId]);
        $byBrand = [];
        foreach ($st->fetchAll() as $row) $byBrand[$row['brand']] = $row;

        $demos = [
            ['LG',      'DNS',       'dns-shop.ru',  'GA-B509CECL', '64 999.00', 'demo_receipt_dns.png',      'Чек_DNS.png',      null],
            ['Samsung', 'М.Видео',   'mvideo.ru',    'WW70TA047AX', '42 999.00', 'demo_receipt_mvideo.png',   'Чек_МВидео.png',   'ООО "МВМ"'],
            ['Sony',    'ЭЛЬДОРАДО', 'eldorado.ru',  'KD55X81J',    '59 999.00', 'demo_receipt_eldorado.png', 'Чек_Эльдорадо.png', 'ООО "МВМ"'],
        ];
        $insR = $pdo->prepare('INSERT INTO receipts (appliance_id,file_path,original_name,file_type,file_size) VALUES (?,?,?,?,?)');
        foreach ($demos as [$brand, $store, $domain, $model, $price, $fname, $oname, $legal]) {
            if (!isset($byBrand[$brand])) continue;
            $app = $byBrand[$brand];
            $lines = [$store, $domain];
            if ($legal) $lines[] = $legal;
            array_push($lines,
                'КАССОВЫЙ ЧЕК / ПРИХОД', 'г. Москва, ул. Примерная, 10',
                'Смена 12   Чек № 0045', 'Дата: ' . date('d.m.Y', strtotime($app['purchase_date'])),
                '--------------------------------',
                $app['category'] . ' ' . $brand . ' ' . $model,
                'Цена: ' . $price, 'Гарантия: ' . $app['warranty_months'] . ' мес.',
                '--------------------------------',
                'ИТОГ: ' . $price, 'Оплата: банковской картой', 'Спасибо за покупку!'
            );
            $abs = __DIR__ . '/uploads/' . $fname;
            if (!demoReceiptImage($abs, $lines)) {
                $log[] = 'Демо-чеки пропущены: нет GD или шрифтов Windows.';
                break;
            }
            $insR->execute([$app['id'], 'uploads/' . $fname, $oname, 'image/png', filesize($abs)]);
            $rid = (int)$pdo->lastInsertId;
            $ocr = runReceiptOcr($abs, 'image/png');
            saveOcrResult($pdo, $rid, $ocr);
            if ($ocr['status'] === 'done') {
                $fields = implode(' · ', array_filter([$ocr['brand'], $ocr['model'], $ocr['store'],
                    $ocr['warranty_months'] ? $ocr['warranty_months'] . ' мес.' : null]));
                $log[] = "Демо-чек $store распознан: " . ($fields ?: 'текст получен') . '.';
            } else {
                $log[] = "Демо-чек $store сохранён (превью работает). OCR: " . $ocr['error'];
            }
        }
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
<div class="container py-5" style="max-width:760px">
    <h1 class="h3 mb-4">Установка: учёт бытовой техники + OCR чеков</h1>
    <?php if ($ok): ?>
        <div class="alert alert-success">Установка завершена успешно!</div>
        <ul class="list-group mb-4">
            <?php foreach ($log as $l): ?><li class="list-group-item"><?= htmlspecialchars($l) ?></li><?php endforeach; ?>
        </ul>
        <table class="table table-bordered bg-white">
            <thead class="table-light"><tr><th>Роль</th><th>Логин</th><th>Пароль</th></tr></thead>
            <tbody>
                <tr><td>Администратор</td><td><b>admin</b></td><td><b>admin123</b></td></tr>
                <tr><td>Пользователь (демо-данные)</td><td><b>user</b></td><td><b>user123</b></td></tr>
            </tbody>
        </table>
        <a class="btn btn-primary" href="index.php">Открыть сайт</a>
        <a class="btn btn-outline-primary" href="login.php">Страница входа</a>
        <div class="alert alert-warning mt-4 mb-0">
            Для распознавания установите <b>Tesseract OCR</b> (с русским языком). Python не обязателен.
            После установки удалите файл <b>install.php</b>.
        </div>
    <?php else: ?>
        <div class="alert alert-danger"><b>Ошибка:</b> <?= htmlspecialchars($error) ?></div>
        <p>Проверьте, что в XAMPP запущены <b>Apache</b> и <b>MySQL</b>, и повторите попытку.</p>
    <?php endif; ?>
</div>
</body>
</html>