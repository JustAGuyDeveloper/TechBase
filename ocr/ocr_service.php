<?php
/**
 * Сервис распознавания чеков. Не зависит от config.php (можно вызывать из install.php).
 * Движки: 1) python ocr/receipt_ocr.py  2) прямой вызов tesseract + PHP-парсер.
 * Если ничего не установлено — загрузка чека НЕ ломается, статус = failed.
 */

function ocrOpt(string $name, $default) { return defined($name) ? constant($name) : $default; }

/** Подготовка картинки: уменьшаем огромные фото для скорости OCR (GD есть в XAMPP). */
function ocrPreprocess(string $abs): ?string {
    if (!function_exists('imagecreatefromstring')) return null;
    $data = @file_get_contents($abs);
    if ($data === false) return null;
    $img = @imagecreatefromstring($data);
    if (!$img) return null;
    $w = imagesx($img);
    if ($w <= 1800) { imagedestroy($img); return null; }
    $scaled = imagescale($img, 1800);
    imagedestroy($img);
    if (!$scaled) return null;
    $tmp = dirname($abs) . '/ocr_tmp_' . bin2hex(random_bytes(6)) . '.jpg';
    $ok = imagejpeg($scaled, $tmp, 92);
    imagedestroy($scaled);
    return $ok ? $tmp : null;
}

/** Главная функция: распознать чек. Возвращает统一的 массив результата. */
function runReceiptOcr(string $absImage, string $mime): array {
    $base = ['status' => 'failed', 'text' => null, 'brand' => null, 'model' => null,
             'store' => null, 'warranty_months' => null, 'engine' => null, 'error' => null];

    if (!ocrOpt('OCR_ENABLED', true))   return $base + ['error' => 'OCR отключён в config.php'];
    if (!is_file($absImage))            return $base + ['error' => 'Файл не найден на диске'];
    if ($mime === 'application/pdf')    return $base + ['status' => 'unsupported',
        'error' => 'OCR выполняется для JPG/PNG; PDF сохранён и доступен для просмотра/скачивания'];
    if (!function_exists('exec'))       return $base + ['error' => 'Функция exec() отключена в php.ini'];

    $lang   = ocrOpt('OCR_LANG', 'rus+eng');
    $tess   = ocrOpt('OCR_TESSERACT', 'C:\Program Files\Tesseract-OCR\tesseract.exe');
    $python = ocrOpt('OCR_PYTHON', 'python');
    $script = __DIR__ . '/receipt_ocr.py';

    $tmp = ocrPreprocess($absImage);   // уменьшенная копия для больших фото
    $work = $tmp ?: $absImage;
    $pyError = null;

    // --- Движок 1: Python (только стандартная библиотека) ---
    if ($python !== '' && is_file($script)) {
        $cmd = escapeshellarg($python) . ' ' . escapeshellarg($script) . ' ' . escapeshellarg($work)
             . ' --lang ' . escapeshellarg($lang) . ' --tesseract ' . escapeshellarg($tess) . ' 2>NUL';
        $out = []; $code = 0;
        @exec($cmd, $out, $code);
        $json = json_decode(implode("\n", $out), true);
        if (is_array($json) && !empty($json['ok'])) {
            if ($tmp) @unlink($tmp);
            $f = $json['fields'] ?? [];
            return [
                'status' => 'done', 'text' => (string)($json['text'] ?? ''),
                'brand' => $f['brand'] ?? null, 'model' => $f['model'] ?? null,
                'store' => $f['store'] ?? null,
                'warranty_months' => isset($f['warranty_months']) ? (int)$f['warranty_months'] : null,
                'engine' => 'python+tesseract', 'error' => null,
            ];
        }
        $pyError = is_array($json) ? ($json['error'] ?? null) : null;
    }

    // --- Движок 2: прямой вызов Tesseract + парсер на PHP ---
    $tessBin = is_file($tess) ? $tess : 'tesseract';
    $cmd = escapeshellarg($tessBin) . ' ' . escapeshellarg($work)
         . ' stdout -l ' . escapeshellarg($lang) . ' --oem 1 --psm 6 2>NUL';
    $out = []; $code = 0;
    @exec($cmd, $out, $code);
    if ($tmp) @unlink($tmp);
    $text = trim(implode("\n", $out));

    if ($code === 0 && $text !== '') {
        return ['status' => 'done', 'text' => $text, 'engine' => 'tesseract-direct', 'error' => null]
             + parseReceiptText($text);
    }
    if ($code === 0 && $text === '') {
        return $base + ['error' => 'Текст на изображении не распознан (попробуйте более чёткое фото)'];
    }
    return $base + ['error' => $pyError ?: 'Tesseract OCR не найден. Установите его (см. инструкцию) '
        . 'или укажите путь в OCR_TESSERACT в config.php'];
}

/** Парсер текста чека на PHP (резерв, логика идентична receipt_ocr.py). */
function parseReceiptText(string $text): array {
    $low = str_replace('ё', 'е', mb_strtolower($text, 'UTF-8'));

    // Магазин
    $stores = [
        'DNS'         => ['dns', 'днс', 'dns-shop'],
        'М.Видео'     => ['м.видео', 'м видео', 'мвидео', 'mvideo', 'мвм'],
        'Эльдорадо'   => ['эльдорадо', 'эльдорадо', 'eldorado'],
        'Ситилинк'    => ['ситилинк', 'citilink'],
        'Технопарк'   => ['технопарк', 'technopark'],
        'Ozon'        => ['ozon', 'озон'],
        'Wildberries' => ['wildberries', 'вайлдберриз'],
    ];
    $store = null; $best = 0;
    foreach ($stores as $name => $keys) {
        $score = 0;
        foreach ($keys as $k) $score += substr_count($low, $k);
        if ($score > $best) { $best = $score; $store = $name; }
    }

    // Бренд (самое раннее вхождение)
    $brands = [
        'Samsung' => ['samsung', 'самсунг'], 'LG' => ['lg', 'лджи', 'элджи', 'goldstar'],
        'Bosch' => ['bosch', 'бош'], 'Siemens' => ['siemens', 'сименс'],
        'Indesit' => ['indesit', 'индезит'], 'Hotpoint' => ['hotpoint'],
        'Ariston' => ['ariston', 'аристон'], 'Beko' => ['beko', 'беко'],
        'Candy' => ['candy', 'канди'], 'Haier' => ['haier', 'хайер'],
        'Hisense' => ['hisense', 'хайсенс'], 'TCL' => ['tcl'], 'Sony' => ['sony', 'сони'],
        'Philips' => ['philips', 'филипс'], 'Panasonic' => ['panasonic', 'панасоник'],
        'Sharp' => ['sharp', 'шарп'], 'Toshiba' => ['toshiba', 'тошиба'],
        'Midea' => ['midea', 'мидеа'], 'Gorenje' => ['gorenje', 'горенье'],
        'Electrolux' => ['electrolux', 'электролюкс'], 'Zanussi' => ['zanussi', 'занусси'],
        'Whirlpool' => ['whirlpool', 'вирпул'], 'ATLANT' => ['atlant', 'атлант'],
        'Бирюса' => ['biryusa', 'бирюса'], 'POZIS' => ['pozis', 'позис'],
        'Vestel' => ['vestel', 'вестел'], 'Redmond' => ['redmond', 'редмонд'],
        'Polaris' => ['polaris', 'поларис'], 'Tefal' => ['tefal', 'тефаль', 'тефал'],
        'Braun' => ['braun', 'браун'], 'DeLonghi' => ['delonghi', 'делонги'],
        'Kenwood' => ['kenwood', 'кенвуд'], 'Bork' => ['bork', 'борк'],
        'Xiaomi' => ['xiaomi', 'сяоми'], 'Vitek' => ['vitek', 'витек'],
        'DEXP' => ['dexp'], 'Hiberg' => ['hiberg'], 'Weissgauff' => ['weissgauff'],
        'Liebherr' => ['liebherr', 'либхер'], 'Karcher' => ['karcher', 'керхер'],
    ];
    $lines = preg_split('/\r\n|\n|\r/', $text);
    $brand = null; $brandLine = -1; $brandCol = PHP_INT_MAX;
    foreach ($lines as $i => $line) {
        $ll = str_replace('ё', 'е', mb_strtolower($line, 'UTF-8'));
        foreach ($brands as $name => $aliases) {
            foreach ($aliases as $a) {
                $col = null;
                if (preg_match('/^[a-z]{2,4}$/', $a)) {
                    if (preg_match('/\b' . $a . '\b/u', $ll, $m, PREG_OFFSET_CAPTURE)) $col = $m[0][1];
                } else {
                    $p = mb_strpos($ll, $a);
                    if ($p !== false) $col = $p;
                }
                if ($col !== null && ($brandLine === -1 || $i < $brandLine
                        || ($i === $brandLine && $col < $brandCol))) {
                    $brand = $name; $brandLine = $i; $brandCol = $col;
                }
            }
        }
    }

    // Модель
    $model = null;
    if (preg_match('/модель\s*[:\-]?\s*([A-Za-z0-9][A-Za-z0-9\-\/\.]{3,23})/ui', $text, $m)) {
        $model = strtoupper(trim($m[1], '-/.'));
    } elseif ($brandLine >= 0) {
        $isModel = function (string $tok): bool {
            $tok = trim($tok, '-/.');
            return strlen($tok) >= 5 && strlen($tok) <= 24
                && preg_match('/^[A-Z0-9\-\/]+$/', $tok)
                && preg_match('/\d/', $tok)
                && preg_match_all('/[A-Z]/', $tok) >= 2;
        };
        for ($i = $brandLine; $i < min(count($lines), $brandLine + 3); $i++) {
            if (preg_match_all('/[A-Z0-9][A-Z0-9\-\/]{3,23}/', $lines[$i], $mm)) {
                foreach ($mm[0] as $tok) {
                    if ($isModel($tok)) { $model = trim($tok, '-/'); break 2; }
                }
            }
        }
    }

    // Гарантия
    $wm = null;
    if (preg_match('/гарант[^\n]{0,40}?(\d{1,3})\s*мес/u', $low, $m))           $wm = (int)$m[1];
    elseif (preg_match('/гарант[^\n]{0,40}?(\d{1,2})\s*(?:год|года|лет)/u', $low, $m)) $wm = (int)$m[1] * 12;
    elseif (preg_match('/гарант[^\n]{0,20}?мес[^\n]{0,12}?(\d{1,3})/u', $low, $m))     $wm = (int)$m[1];
    elseif (preg_match('/(\d{1,3})\s*мес[^\n]{0,20}?гарант/u', $low, $m))              $wm = (int)$m[1];
    if ($wm !== null && ($wm < 1 || $wm > 120)) $wm = null;

    return ['brand' => $brand, 'model' => $model, 'store' => $store, 'warranty_months' => $wm];
}

/** Запись/обновление результата OCR (receipt_id UNIQUE). */
function saveOcrResult(PDO $pdo, int $receiptId, array $r): void {
    $pdo->prepare('INSERT INTO receipt_ocr
        (receipt_id, status, raw_text, brand, model, store, warranty_months, engine, error, processed_at)
        VALUES (?,?,?,?,?,?,?,?,?,NOW())
        ON DUPLICATE KEY UPDATE
        status=VALUES(status), raw_text=VALUES(raw_text), brand=VALUES(brand), model=VALUES(model),
        store=VALUES(store), warranty_months=VALUES(warranty_months), engine=VALUES(engine),
        error=VALUES(error), processed_at=NOW()')
        ->execute([$receiptId, $r['status'], $r['text'] ?? null, $r['brand'] ?? null, $r['model'] ?? null,
                   $r['store'] ?? null, $r['warranty_months'] ?? null, $r['engine'] ?? null, $r['error'] ?? null]);
}