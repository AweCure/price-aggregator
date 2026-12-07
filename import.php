<?php
$route = 'import.php';
require __DIR__.'/layout.php';
[$lastDate,$supplierId,$lastFile,$lastStatus] = $history[0];
?>
<main class="wrap"><div class="heading"><div><h1>Імпорт прайсів</h1><p>Завантажте файл із закупівельними цінами постачальника</p></div></div>
<div class="columns"><section class="card pad"><h2>Завантаження прайсу</h2>
<div class="controls supplier"><label>Постачальник<select><option>Оберіть постачальника</option><?php foreach($suppliers as $s): ?><option><?= $s ?></option><?php endforeach ?></select></label><button class="link">+ Додати постачальника</button></div>
<div class="drop"><svg width="76" height="56" viewBox="0 0 76 56" fill="none" stroke="currentColor" stroke-width="5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M24 47h-6a14 14 0 0 1-1-28 21 21 0 0 1 40-2 15 15 0 0 1 0 30h-6M38 51V28m-9 9 9-9 9 9"/></svg>
<strong>Перетягніть файл сюди</strong><small>CSV або XML</small><label class="outline file">Вибрати файл<input type="file" accept=".csv,.xml"></label></div>
<div class="import-action"><button class="primary">Імпортувати</button></div></section>
<section class="card pad"><h2>Останній імпорт</h2><span class="status"><?= $lastStatus ?></span><h3><?= $lastFile ?></h3><p><?= $suppliers[$supplierId] ?></p><p><?= $lastDate ?></p>
<dl><?php foreach($lastImportCounts as $label=>$value): ?><div><dt><?= $label ?></dt><dd><?= $value ?></dd></div><?php endforeach ?></dl></section></div>
<section class="card listing history"><h2>Історія імпорту</h2><div class="scroll"><table><thead><tr><th>Дата й час</th><th>Постачальник</th><th>Файл</th><th>Статус</th></tr></thead><tbody>
<?php foreach($history as [$date,$id,$file,$status]): ?><tr><td><?= $date ?></td><td><?= $suppliers[$id] ?></td><td><?= $file ?></td><td><span class="status <?= $status==='Успішно'?'':'warn' ?>"><?= $status ?></span></td></tr><?php endforeach ?>
</tbody></table></div></section></main></body></html>