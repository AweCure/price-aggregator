<?php
require __DIR__.'/analytics_data.php';
$total = count($rows);
$pageCount = max(1, (int)ceil($total / $perPage));
$page = min($pageCount, max(1, (int)filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT)));
$offset = ($page - 1) * $perPage;
$pageRows = array_slice($rows, $offset, $perPage, true);
$params = ($summary ? ['view'=>'summary'] : []) + $filters;
function tableUrl($params) { return 'analytics.php?'.http_build_query($params); }
function sortHeading($key, $label, $params) {
    $active = ($params['sort'] ?? '') === $key;
    $descending = $active && $params['dir'] === 'desc';
    $params['sort'] = $key;
    $params['dir'] = $active && !$descending ? 'desc' : 'asc';
    $aria = $active ? ' aria-sort="'.($descending ? 'descending' : 'ascending').'"' : '';
    $arrow = $active ? ($descending ? ' ↓' : ' ↑') : '';
    return '<th class="'.($key === 'name' ? '' : 'num').'"'.$aria.'><a href="'.h(tableUrl($params)).'">'.$label.$arrow.'</a></th>';
}
require __DIR__.'/layout.php';
?>
<main class="wrap<?= $summary ? ' summary-price' : '' ?>"><div class="heading"><div><h1><?= $summary?'Зведений прайс':'Аналіз закупівельних цін' ?></h1>
<?php if($summary): ?><p>Ціни продажу з урахуванням націнки</p><?php endif ?></div>
<form action="export.php" method="get"><?php foreach ($filters as $key=>$value): ?><input type="hidden" name="<?= h($key) ?>" value="<?= h($value) ?>"><?php endforeach ?><button class="outline" <?= !$rows || !$markupValid ? 'disabled' : '' ?>><span aria-hidden="true">⤓</span> Завантажити CSV</button></form></div>
<?php if(!$summary): ?><section class="stats">
<?php foreach(['Товарів у базі'=>count($items),'Постачальників'=>count($suppliers),'Останнє оновлення'=>$latestDate,'Середня економія'=>($savings ? percent(array_sum($savings)/count($savings)) : '—')] as $label=>$value): ?>
<div class="card stat"><small><?= $label ?></small><b><?= $value ?></b></div><?php endforeach ?></section><?php endif ?>
<section class="card filters"><form id="pricing" class="controls" action="analytics.php" method="get">
<?php if($summary): ?><input type="hidden" name="view" value="summary"><?php endif ?>
<?php foreach ($tableOptions as $key=>$value): ?><input type="hidden" name="<?= h($key) ?>" value="<?= h($value) ?>"><?php endforeach ?>
<label class="search">Пошук<input type="search" name="q" value="<?= h($search) ?>" placeholder="Назва або артикул"></label>
<label>Є в постачальника<select name="supplier"><option value="">Усі постачальники</option><?php foreach($suppliers as $id=>$s): ?><option value="<?= $id ?>" <?= (string)$id===$selectedSupplier ? 'selected' : '' ?>><?= h($s) ?></option><?php endforeach ?></select></label>
<div class="markup"><label for="markup">Націнка, %</label><input id="markup" aria-describedby="markup-error" type="text" inputmode="decimal" name="markup" value="<?= h($markupInput) ?>" <?= !$markupValid ? 'aria-invalid="true"' : '' ?>>
<small id="markup-error" aria-live="polite"><?= $markupValid ? '' : 'Від 0 до 500%' ?></small></div>
<button class="primary" type="submit">Застосувати</button>
<a href="<?= h($resetUrl) ?>">Скинути фільтри</a></form>
<div class="options">
<label>Рахувати від <select form="pricing" name="base"><?php foreach($bases as $key=>$label): ?><option value="<?= $key ?>" <?= $key===$base?'selected':'' ?>><?= $label ?></option><?php endforeach ?></select></label>
<label>Округлення <select form="pricing" name="rounding"><?php foreach($roundingLabels as $key=>$label): ?><option value="<?= $key ?>" <?= $key===$rounding?'selected':'' ?>><?= $label ?></option><?php endforeach ?></select></label></div></section>
<section class="card listing"><div class="table-title"><h2><?= $summary?'Позиції прайсу':'Порівняння цін' ?></h2><form method="get" action="analytics.php">
<?php foreach ($params as $key=>$value): if ($key==='per_page') continue; ?><input type="hidden" name="<?= h($key) ?>" value="<?= h($value) ?>"><?php endforeach ?>
<select aria-label="Товарів на сторінці" name="per_page" onchange="this.form.requestSubmit()"><?php foreach ([20,50] as $size): ?><option value="<?= $size ?>" <?= $size===$perPage?'selected':'' ?>><?= $size ?> на сторінці</option><?php endforeach ?></select><noscript><button>Показати</button></noscript></form></div>
<?php if ($summary && $markupValid): ?>
<p class="applied-price" aria-label="Застосовані налаштування ціни">
    <span><?= h($bases[$base]) ?></span> · <span>Націнка <?= h(str_replace('.', ',', $decimal)) ?>%</span> · <span><?= h($roundingLabels[$rounding]) ?></span>
</p>
<?php endif ?>
<?php if (!$hasPrices): ?><footer>Дані відсутні <a href="import.php">Імпорт прайсів</a></footer>
<?php elseif (!$rows): ?><footer>За вашим запитом нічого не знайдено</footer>
<?php else: ?><div class="scroll"><table><thead><tr><th>Артикул</th><?= sortHeading('name','Назва товару',$params) ?><?= sortHeading('min','Мін. ціна',$params) ?><th><?= $summary ? 'У кого мін. ціна' : 'Постачальник' ?></th><th class="num">Сер. геометрична</th>
<?php if(!$summary): ?><?= sortHeading('spread','Розкид',$params) ?><?php endif ?><?= sortHeading('sale','Ціна продажу',$params) ?></tr></thead><tbody>
<?php foreach($pageRows as $productId => [$sku,$name,$offers,$mean,$spread,$sale]): $open = $sku==='XP58'; ?>
<tr><td><b><?php if(!$summary): ?><button class="toggle" aria-controls="offers-<?= $productId ?>" aria-expanded="<?= $open?'true':'false' ?>"><?= h($sku) ?></button><?php else: ?><?= h($sku) ?><?php endif ?></b></td>
<td><?= h($name) ?></td><td class="num"><?= money($offers[0][1]) ?></td><td><?= h($suppliers[$offers[0][0]]) ?></td><td class="num"><?= money($mean) ?></td>
<?php if(!$summary): ?><td class="num"><span class="status <?= $spread>20?'warn':'' ?>"><?= percent($spread) ?></span></td><?php endif ?><td class="num <?= $summary?'sale':'' ?>"><?= $sale === null ? '—' : money($sale) ?></td></tr>
<?php if(!$summary): ?><tr id="offers-<?= $productId ?>" class="details" <?= $open?'':'hidden' ?>><td colspan="7"><div class="offer-box">
<?php foreach($offers as [$id,$price,$date]): ?><div class="offer"><span><?= h($suppliers[$id]) ?></span><span class="num"><?= money($price) ?></span><span><?php if($price==$offers[0][1]): ?><b class="status">Найвигідніша</b><?php endif ?></span><time><?= h($date) ?></time></div><?php endforeach ?>
</div></td></tr><?php endif; endforeach ?></tbody></table></div>
<footer>Показано <?= $offset+1 ?>–<?= $offset+count($pageRows) ?> із <?= $total ?>
<?php if ($pageCount>1): ?><nav aria-label="Сторінки таблиці">
<?php if ($page>1): ?><a href="<?= h(tableUrl($params+['page'=>$page-1])) ?>">Назад</a><?php endif ?>
<span><?= $page ?> / <?= $pageCount ?></span>
<?php if ($page<$pageCount): ?><a href="<?= h(tableUrl($params+['page'=>$page+1])) ?>">Далі</a><?php endif ?></nav><?php endif ?></footer><?php endif ?></section></main>
<script>
const markup = document.getElementById('markup');
const hint = document.getElementById('markup-error');
function validateMarkup() {
    const decimal = markup.value.trim().replace(',', '.');
    const valid = /^(?:\d+(?:\.\d*)?|\.\d+)$/.test(decimal) && Number(decimal) <= 500;
    if (valid) markup.removeAttribute('aria-invalid');
    else markup.setAttribute('aria-invalid', 'true');
    hint.textContent = valid ? '' : 'Від 0 до 500%';
    return valid;
}
markup.addEventListener('input', validateMarkup);
document.getElementById('pricing').addEventListener('submit', event => {
    if (!validateMarkup()) {
        event.preventDefault();
        markup.focus({preventScroll:true});
    }
});
document.querySelectorAll('.toggle').forEach(button => {
    button.addEventListener('click', () => {
        const row = document.getElementById(button.getAttribute('aria-controls'));
        row.hidden = !row.hidden;
        button.setAttribute('aria-expanded', String(!row.hidden));
    });
});
</script></body></html>