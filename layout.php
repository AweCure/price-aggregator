<?php
if ($route === 'import.php') {
    require __DIR__.'/demo.php';
}
$tabs = ['analytics.php'=>'Порівняння цін','analytics.php?view=summary'=>'Зведений прайс','import.php'=>'Імпорт прайсів'];
?>
<!doctype html><html lang="uk"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title><?= $tabs[$route] ?> · Аналіз цін</title><link rel="stylesheet" href="prices.css"></head><body>
<header><div class="wrap top"><strong class="brand"><i aria-hidden="true"><span></span></i> Аналіз цін</strong><nav><?php foreach ($tabs as $href=>$label):
    $url = $href;
    if (!empty($filters) && $href !== 'import.php') {
        $url .= (strpos($href, '?') === false ? '?' : '&').http_build_query($filters);
    }
?><a href="<?= htmlspecialchars($url, ENT_QUOTES, 'UTF-8') ?>" <?= $route===$href?'aria-current="page"':'' ?>><?= $label ?></a><?php endforeach ?></nav></div></header>