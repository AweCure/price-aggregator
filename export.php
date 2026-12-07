<?php
require __DIR__.'/analytics_data.php';
if (!$markupValid) {
    http_response_code(400);
    exit('Від 0 до 500%');
}
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="summary_price_'.date('Y-m-d').'.csv"');
$out = fopen('php://output','wb');
fwrite($out,"\xEF\xBB\xBF");
fputcsv($out,['Артикул','Назва товару','Мін. закупівельна ціна','Постачальник із мін. ціною','Середня геометрична','Ціна продажу'],';','"','');
foreach ($rows as [$sku,$name,$offers,$mean,$spread,$sale]) {
    [$supplier,$min] = $offers[0];
    fputcsv($out,[$sku,$name,number_format($min,2,',',''),$suppliers[$supplier],
        number_format($mean,2,',',''),number_format($sale,2,',','')],';','"','');
}
fclose($out);