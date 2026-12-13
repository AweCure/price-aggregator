<?php
// import.php: модуль імпорту прайс-листів (Микита)
require_once __DIR__ . '/db.php';

$errors = [];   // список проблем (рядки, які не вдалося імпортувати)
$stats  = null; // підсумок імпорту

// ---------- Допоміжні функції ----------

// Приводимо текст до UTF-8 (прибираємо BOM, за потреби перекодовуємо з Windows-1251)
function toUtf8(string $text): string {
    $text = preg_replace('/^\xEF\xBB\xBF/', '', $text);
    if (!mb_check_encoding($text, 'UTF-8')) {
        $text = mb_convert_encoding($text, 'UTF-8', 'Windows-1251');
    }
    return $text;
}

// Артикул: великі літери, без пробілів, дефісів і підкреслень ("xp-58" -> "XP58")
function normalizeSku(string $sku): string {
    $sku = mb_strtoupper(trim($sku), 'UTF-8');
    return preg_replace('/[\s\-_]+/u', '', $sku);
}

// Ціна: "1 200,50 грн" -> 1200.50. Якщо не вдалося, повертаємо null

// Нормалізація та перевірка закупівельної ціни
function normalizePrice(string $raw): ?float {
    // Видаляємо звичайні та нерозривні пробіли
    $raw = str_replace(["\xC2\xA0", ' '], '', trim($raw));

    // Видаляємо позначення валюти в кінці ціни
    $raw = preg_replace('/грн\.?$/iu', '', $raw);

    // Замінюємо десяткову кому на крапку
    $raw = str_replace(',', '.', $raw);

    // Перевіряємо правильність числового формату
    if (!preg_match('/^[0-9]+(?:\.[0-9]+)?$/D', $raw)) {
        return null;
    }

    // Округлюємо до копійок
    $price = round((float)$raw, 2);

    // Перевіряємо допустимий діапазон ціни
    return ($price > 0 && $price < 99999999) ? $price : null;
}


// Читання CSV: повертає список рядків у єдиному вигляді
function parseCsv(string $path): array {
    $text  = toUtf8(file_get_contents($path));
    $lines = preg_split('/\R/u', $text, -1, PREG_SPLIT_NO_EMPTY);
    if (count($lines) < 2) {
        throw new Exception('У файлі немає даних (потрібен заголовок і хоча б один рядок).');
    }
    // Роздільник: ; або ,
    $delimiter = substr_count($lines[0], ';') >= substr_count($lines[0], ',') ? ';' : ',';
    array_shift($lines); // пропускаємо заголовок

    $rows = [];
    foreach ($lines as $i => $line) {
        $r = str_getcsv($line, $delimiter);
        $rows[] = [
                'line'  => $i + 2, // номер рядка у файлі
                'sku'   => $r[0] ?? '',
                'name'  => $r[1] ?? '',
                'price' => $r[2] ?? '',
        ];
    }
    return $rows;
}

// Читання XML: підтримує <item>/<product> (sku, name, price) і формат YML (<offer>: vendorCode, name, price)
function parseXml(string $path): array {
    libxml_use_internal_errors(true);
    $xml = simplexml_load_file($path);
    if ($xml === false) {
        throw new Exception('Некоректний XML-файл.');
    }
    $items = $xml->xpath('//item | //offer | //product');
    if (!$items) {
        throw new Exception('У XML не знайдено товарів (теги item, offer або product).');
    }
    $rows = [];
    foreach ($items as $i => $it) {
        $rows[] = [
                'line'  => $i + 1, // номер товару в файлі
                'sku'   => (string)($it->sku ?? $it->vendorCode ?? $it->article ?? $it['id'] ?? ''),
                'name'  => (string)($it->name ?? ''),
                'price' => (string)($it->price ?? ''),
        ];
    }
    return $rows;
}

// ---------- Обробка форми ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        // 1. Перевірка файлу
        if (!isset($_FILES['pricefile']) || $_FILES['pricefile']['error'] !== UPLOAD_ERR_OK) {
            throw new Exception('Файл не завантажено. Оберіть CSV або XML-файл.');
        }
        $ext = strtolower(pathinfo($_FILES['pricefile']['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['csv', 'xml'], true)) {
            throw new Exception('Дозволені лише файли .csv та .xml');
        }

        // 2. Постачальник: або існуючий зі списку, або новий
        $newName = trim($_POST['new_supplier'] ?? '');
        $supplierId = (int)($_POST['supplier_id'] ?? 0);
        if ($newName !== '') {
            $stmt = $pdo->prepare(
                'INSERT INTO suppliers (name) VALUES (:name)
                 ON CONFLICT (name) DO UPDATE SET name = EXCLUDED.name
                 RETURNING id'
            );
            $stmt->execute([':name' => $newName]);
            $supplierId = (int)$stmt->fetchColumn();
        }
        if ($supplierId <= 0) {
            throw new Exception('Оберіть постачальника або впишіть нового.');
        }

        // 3. Читаємо файл (CSV або XML) у єдиний масив рядків
        $path = $_FILES['pricefile']['tmp_name'];
        $rows = ($ext === 'xml') ? parseXml($path) : parseCsv($path);

        // 4. Підготовлені запити (захист від SQL-ін'єкцій)
        $stmtProduct = $pdo->prepare(
            'INSERT INTO products (sku, name) VALUES (:sku, :name)
             ON CONFLICT (sku) DO UPDATE SET name = products.name
             RETURNING id'
        );
        $stmtPrice = $pdo->prepare(
            'INSERT INTO prices (product_id, supplier_id, price) VALUES (:pid, :sid, :price)
             ON CONFLICT (product_id, supplier_id)
             DO UPDATE SET price = EXCLUDED.price, updated_at = CURRENT_TIMESTAMP'
        );

        // 5. Запис у БД однією транзакцією
        $total = 0;
        $ok    = 0;
        $pdo->beginTransaction();
        foreach ($rows as $row) {
            $total++;
            $lineNo = $row['line'];
            $sku    = normalizeSku($row['sku']);
            $name   = trim($row['name']);
            $price  = normalizePrice($row['price']);

            if ($sku === '' || $name === '') {
                $errors[] = "Рядок $lineNo: порожній артикул або назва";
                continue;
            }
            if ($price === null) {
                $errors[] = "Рядок $lineNo: некоректна ціна «" . $row['price'] . "»";
                continue;
            }

            $stmtProduct->execute([':sku' => $sku, ':name' => $name]);
            $productId = (int)$stmtProduct->fetchColumn();
            $stmtPrice->execute([':pid' => $productId, ':sid' => $supplierId, ':price' => $price]);
            $ok++;
        }

        // 6. Журнал імпорту
        $stmtLog = $pdo->prepare(
            'INSERT INTO import_log (supplier_id, filename, rows_total, rows_ok)
             VALUES (:sid, :fn, :total, :ok)'
        );
        $stmtLog->execute([
            ':sid' => $supplierId,
            ':fn' => $_FILES['pricefile']['name'],
            ':total' => $total,
            ':ok' => $ok,
        ]);
        $pdo->commit();

        $stats = ['total' => $total, 'ok' => $ok, 'failed' => $total - $ok];
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $errors[] = $e->getMessage();
    }
}

// ---------- Дані для сторінки ----------

// ---------- Дані для сторінки ----------

$suppliers = $pdo->query(
        'SELECT id, name FROM suppliers ORDER BY name'
)->fetchAll();

$log = $pdo->query(
        'SELECT l.imported_at, s.name AS supplier,
            l.filename, l.rows_total, l.rows_ok
     FROM import_log l
     JOIN suppliers s ON s.id = l.supplier_id
     ORDER BY l.imported_at DESC LIMIT 10'
)->fetchAll();

// Загальна статистика бази даних
$counts = $pdo->query(
        'SELECT
        (SELECT COUNT(*) FROM suppliers) AS suppliers,
        (SELECT COUNT(*) FROM products) AS products,
        (SELECT COUNT(*) FROM prices) AS prices,
        (SELECT COUNT(*) FROM import_log) AS imports'
)->fetch();

$cards = [
        'Постачальників' => $counts['suppliers'],
        'Товарів у базі' => $counts['products'],
        'Закупівельних цін' => $counts['prices'],
        'Всього імпортів' => $counts['imports']
];

// Підключення спільної навігації
$route = 'import.php';

require __DIR__ . '/layout.php';
?>

<main class="wrap import-page">

    <div class="heading">
        <div>
            <h1>Імпорт прайс-листів</h1>
            <p>Завантаження та нормалізація даних постачальників</p>
        </div>
    </div>

    <!-- Загальна статистика -->
    <section class="stats">

        <?php foreach ($cards as $label => $value): ?>

            <div class="card stat">
                <small><?= htmlspecialchars($label) ?></small>
                <b><?= (int)$value ?></b>
            </div>

        <?php endforeach; ?>

    </section>

    <div class="columns">

        <!-- Форма імпорту -->
        <section class="card pad">

            <h2>Завантаження прайс-листа</h2>

            <form method="POST"
                  action="import.php"
                  enctype="multipart/form-data">

                <div class="controls supplier">

                    <label>
                        Постачальник

                        <select name="supplier_id">

                            <option value="0">
                                Оберіть постачальника
                            </option>

                            <?php foreach ($suppliers as $s): ?>

                                <option value="<?= (int)$s['id'] ?>">
                                    <?= htmlspecialchars($s['name']) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>
                    </label>

                    <label>
                        Або новий постачальник

                        <input type="text"
                               name="new_supplier"
                               maxlength="255"
                               placeholder="Введіть назву">
                    </label>

                </div>

                <p>
                    Оберіть наявного постачальника або
                    введіть назву нового.
                </p>

                <div class="drop">

                    <svg width="48" height="48"
                         viewBox="0 0 24 24"
                         fill="none"
                         stroke="currentColor"
                         stroke-width="1.5"
                         stroke-linecap="round"
                         stroke-linejoin="round"
                         aria-hidden="true">

                        <path d="M12 16V4"/>
                        <path d="m7 9 5-5 5 5"/>
                        <path d="M4 16v4h16v-4"/>

                    </svg>

                    <strong>Завантажте прайс-лист</strong>

                    <small>
                        Підтримувані формати: CSV та XML
                    </small>

                    <label class="file">
                        Обрати файл

                        <input type="file"
                               id="pricefile"
                               name="pricefile"
                               accept=".csv,.xml"
                               required>
                    </label>

                    <small id="file-name" aria-live="polite">
                        Файл не обрано
                    </small>

                </div>

                <div class="import-action">

                    <button class="primary" type="submit">
                        Імпортувати прайс-лист
                    </button>

                </div>

            </form>

        </section>

        <!-- Інформація та результати імпорту -->
        <section class="card pad">

            <h2>Результат імпорту</h2>

            <?php if ($stats): ?>

                <span class="status <?= $stats['failed'] > 0 ? 'warn' : '' ?>">

                    <?= $stats['failed'] > 0
                            ? 'Завершено з пропусками'
                            : 'Імпорт завершено' ?>

                </span>

                <dl>
                    <div>
                        <dt>Оброблено рядків</dt>
                        <dd><?= (int)$stats['total'] ?></dd>
                    </div>

                    <div>
                        <dt>Успішно імпортовано</dt>
                        <dd class="import-success">
                            <?= (int)$stats['ok'] ?>
                        </dd>
                    </div>

                    <div>
                        <dt>Пропущено через помилки</dt>
                        <dd class="import-failed">
                            <?= (int)$stats['failed'] ?>
                        </dd>
                    </div>
                </dl>

            <?php elseif ($errors): ?>

                <span class="status warn">
                    Імпорт не виконано
                </span>

                <p>
                    Перевірте повідомлення про помилки.
                </p>

            <?php else: ?>

                <p>
                    Завантажте файл, щоб переглянути
                    результати його обробки.
                </p>

            <?php endif; ?>

            <h3>Вимоги до файлу</h3>

            <p>
                <b>CSV:</b> артикул, назва товару та ціна.
                Роздільник — кома або крапка з комою.
            </p>

            <p>
                <b>XML:</b> підтримуються елементи
                item, product та offer (YML).
            </p>

            <p>
                Артикули, ціни та кодування CSV
                нормалізуються автоматично.
            </p>

        </section>

    </div>

    <!-- Повідомлення про помилки -->
    <?php if ($errors): ?>

        <section class="card pad import-errors" role="alert">

            <h2>Помилки під час імпорту</h2>

            <ul>
                <?php foreach ($errors as $e): ?>

                    <li><?= htmlspecialchars($e) ?></li>

                <?php endforeach; ?>
            </ul>

        </section>

    <?php endif; ?>

    <!-- Журнал імпортів -->
    <section class="card listing history">

        <h2>Історія імпортів</h2>

        <?php if (!$log): ?>

            <footer>Історія імпортів поки порожня</footer>

        <?php else: ?>

            <div class="scroll">

                <table>

                    <thead>
                    <tr>
                        <th>Дата завантаження</th>
                        <th>Постачальник</th>
                        <th>Назва файлу</th>
                        <th class="num">Рядків</th>
                        <th class="num">Успішно</th>
                        <th class="num">Помилок</th>
                        <th>Статус</th>
                    </tr>
                    </thead>

                    <tbody>

                    <?php foreach ($log as $r): ?>

                        <?php
                        $total = (int)$r['rows_total'];
                        $ok = (int)$r['rows_ok'];
                        $failed = $total - $ok;
                        ?>

                        <tr>
                            <td>
                                <?= htmlspecialchars($r['imported_at']) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($r['supplier']) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($r['filename']) ?>
                            </td>

                            <td class="num"><?= $total ?></td>

                            <td class="num"><?= $ok ?></td>

                            <td class="num"><?= $failed ?></td>

                            <td>
                                    <span class="status <?= $failed > 0 ? 'warn' : '' ?>">

                                        <?= $failed > 0
                                                ? 'З пропусками'
                                                : 'Успішно' ?>

                                    </span>
                            </td>
                        </tr>

                    <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

            <footer>
                Останні <?= count($log) ?> імпортів
            </footer>

        <?php endif; ?>

    </section>

</main>

<script>
    const fileInput = document.getElementById('pricefile');
    const fileName = document.getElementById('file-name');

    fileInput.addEventListener('change', function () {
        fileName.textContent = this.files.length
            ? this.files[0].name
            : 'Файл не обрано';
    });
</script>

</body>
</html>
