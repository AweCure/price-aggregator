<?php
$summary = ($_GET['view'] ?? '') === 'summary';
$route = $summary ? 'analytics.php?view=summary' : 'analytics.php';
require __DIR__.'/db.php';
try {
    $query = $pdo->query("
        SELECT p.id AS product_id, p.sku, p.name AS product_name,
               s.id AS supplier_id, s.name AS supplier_name, pr.price,
               pr.updated_at, to_char(pr.updated_at, 'DD.MM.YYYY') AS price_date
        FROM prices pr
        FULL JOIN products p ON p.id = pr.product_id
        FULL JOIN suppliers s ON s.id = pr.supplier_id
        ORDER BY p.sku, pr.price, s.id
    ");
} catch (PDOException $error) {
    http_response_code(500);
    exit('Не вдалося прочитати дані аналітики з PostgreSQL.');
}
$items = [];
$suppliers = [];
$latest = '';
$latestDate = '—';
foreach ($query as $record) {
    $id = $record['product_id'];
    $supplier = $record['supplier_id'];
    if ($supplier !== null) {
        $suppliers[$supplier] = $record['supplier_name'];
    }
    if ($id === null) {
        continue;
    }
    $items[$id] ??= [$record['sku'], $record['product_name'], []];
    if ($record['price'] !== null) {
        $items[$id][2][] = [$supplier, (float)$record['price'], $record['price_date'] ?? '—'];
        if ($record['updated_at'] > $latest) {
            $latest = $record['updated_at'];
            $latestDate = $record['price_date'];
        }
    }
}
asort($suppliers, SORT_NATURAL);
function h($text) { return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
$search = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$selectedSupplier = is_string($_GET['supplier'] ?? null) ? $_GET['supplier'] : '';
$markupInput = $_GET['markup'] ?? '15';
$markupInput = is_string($markupInput) ? trim($markupInput) : '';
$decimal = str_replace(',', '.', $markupInput);
$markupValid = preg_match('/^(?:\d+(?:\.\d*)?|\.\d+)$/D', $decimal) && (float)$decimal <= 500;
$bases = ['geometric'=>'Середня геометрична','min'=>'Мінімальна ціна'];
$precisions = ['cent'=>2,'uah'=>0,'ten'=>-1];
$roundingLabels = ['cent'=>'До копійок','uah'=>'До гривні','ten'=>'До найближчих 10 грн'];
$base = $_GET['base'] ?? 'geometric';
$rounding = $_GET['rounding'] ?? 'cent';
if (!is_string($base) || !isset($bases[$base])) { $base = 'geometric'; }
if (!is_string($rounding) || !isset($precisions[$rounding])) { $rounding = 'cent'; }
$settings = array_diff_assoc(['markup'=>$markupInput,'base'=>$base,'rounding'=>$rounding],
    ['markup'=>'15','base'=>'geometric','rounding'=>'cent']);
$resetUrl = $route . ($settings ? ($summary ? '&' : '?').http_build_query($settings) : '');
$filters = array_filter(['q'=>$search,'supplier'=>$selectedSupplier],'strlen') + $settings;
function money($price) { return number_format($price, 2, ',', ' ').' ₴'; }
function percent($value) { return number_format($value, 1, ',', ' ').'%'; }
$rows = [];
$savings = [];
$hasPrices = false;
foreach ($items as $productId => [$sku,$name,$offers]) {
    if (!$offers) {
        continue;
    }
    $hasPrices = true;
    $prices = array_column($offers,1);
    $min = $prices[0];
    $max = max($prices);
    $mean = exp(array_sum(array_map('log',$prices))/count($prices));
    if (count($offers) >= 2) {
        $savings[] = 100*($mean-$min)/$mean;
    }
    if ($search !== '' && mb_stripos($sku,$search,0,'UTF-8') === false && mb_stripos($name,$search,0,'UTF-8') === false) {
        continue;
    }
    if ($selectedSupplier !== '' && !in_array($selectedSupplier,array_map('strval',array_column($offers,0)),true)) {
        continue;
    }
    $purchasePrice = $base === 'min' ? $min : $mean;
    $sale = $markupValid ? round($purchasePrice*(1+(float)$decimal/100),$precisions[$rounding]) : null;
    $rows[$productId] = [$sku,$name,$offers,$mean,100*($max/$min-1),$sale];
}
$sort = $_GET['sort'] ?? '';
$direction = ($_GET['dir'] ?? '') === 'desc' ? 'desc' : 'asc';
$tableOptions = [];
if (in_array($sort, ['name','min','spread','sale'], true)) {
    $tableOptions = ['sort'=>$sort, 'dir'=>$direction];
    uasort($rows, static function ($a, $b) use ($sort, $direction) {
        switch ($sort) {
            case 'name': $order = strnatcasecmp(mb_strtolower($a[1]), mb_strtolower($b[1])); break;
            case 'min': $order = $a[2][0][1] <=> $b[2][0][1]; break;
            case 'spread': $order = $a[4] <=> $b[4]; break;
            default: $order = $a[5] <=> $b[5];
        }
        return ($direction === 'desc' ? -$order : $order) ?: strcmp($a[0], $b[0]);
    });
}
$perPage = ($_GET['per_page'] ?? '') === '50' ? 50 : 20;
if ($perPage === 50) { $tableOptions['per_page'] = 50; }
$filters += $tableOptions;
