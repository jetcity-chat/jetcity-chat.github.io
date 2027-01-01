<?php
declare(strict_types=1);
require_once __DIR__ . '/informer-lib.php';

header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$visitorId = informer_visitor_id();
$info = informer_client_info();
$statsFile = dirname(__DIR__) . '/.jetcity-informer-stats.php';
$stats = informer_update_stats($statsFile, $visitorId, time(), $info);

if (isset($_GET['ping'])) {
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode([
        'ok' => $stats['ok'],
        'online' => $stats['online'],
        'today' => $stats['today'],
        'total' => $stats['total']
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
?>
<!doctype html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="theme-color" content="#0645ad">
<title>JetCity — информер</title>
<style>
*{box-sizing:border-box}
body{margin:0;padding:2px;background:transparent;color:#0645ad;font:13px Arial,sans-serif}
.informer{width:100%;max-width:100%}
.banner{display:grid;grid-template-columns:minmax(105px,1fr) repeat(3,minmax(75px,auto));align-items:center;gap:10px;width:100%;min-height:54px;padding:8px 12px;border:1px solid #8fbd91;border-radius:12px;background:#dff2df;color:#0645ad;text-align:left;text-decoration:none;box-shadow:0 1px 4px rgba(0,40,120,.10);cursor:pointer}
.banner:focus-visible{outline:3px solid rgba(6,69,173,.3);outline-offset:2px}
.brand{font-size:21px;font-weight:800;letter-spacing:.2px;white-space:nowrap}
.metric{display:flex;min-width:0;flex-direction:column;gap:2px}
.metric-label{color:#5f6f85;font-size:10px;white-space:nowrap}
.metric-value{color:#0645ad;font-size:17px;font-weight:800;line-height:1.1}
.hint{padding:3px 4px 0;color:#6b7280;font-size:10px;text-align:right}
@media(max-width:520px){
 .banner{grid-template-columns:repeat(3,minmax(0,1fr));gap:7px;padding:8px 9px;text-align:center}
 .brand{grid-column:1/-1;font-size:19px}
 .metric{align-items:center}
 .metric-label{font-size:9px}
 .metric-value{font-size:16px}
 .hint{text-align:center}
}
@media(max-width:340px){.metric-label{font-size:8px}.metric-value{font-size:14px}}
</style>
</head>
<body>
<div class="informer">
    <a class="banner" id="informer-banner" href="online.php" target="_top" aria-label="Открыть список активных посетителей" onclick="try{this.href='online.php?return='+encodeURIComponent(window.top.location.href)}catch(e){}">
        <span class="brand">JetCity</span>
        <span class="metric"><span class="metric-label">Сейчас онлайн</span><strong class="metric-value" id="online-count"><?= informer_format_count($stats['online']) ?></strong></span>
        <span class="metric"><span class="metric-label">Посещений сегодня</span><strong class="metric-value" id="today-count"><?= informer_format_count($stats['today']) ?></strong></span>
        <span class="metric"><span class="metric-label">Всего посещений</span><strong class="metric-value" id="total-count"><?= informer_format_count($stats['total']) ?></strong></span>
    </a>
    <div class="hint">Нажмите на баннер, чтобы увидеть, кто сейчас в чате</div>
</div>
<script>
(function(){
    function updateCounts(data){
        if (!data || !data.ok) return;
        document.getElementById('online-count').textContent = Number(data.online).toLocaleString('ru-RU');
        document.getElementById('today-count').textContent = Number(data.today).toLocaleString('ru-RU');
        document.getElementById('total-count').textContent = Number(data.total).toLocaleString('ru-RU');
    }
    function ping(){
        fetch(window.location.pathname + '?ping=1&_=' + Date.now(), {
            method:'GET', cache:'no-store', credentials:'same-origin'
        }).then(function(response){
            if (!response.ok) throw new Error('Informer update failed');
            return response.json();
        }).then(updateCounts).catch(function(){});
    }
    window.setInterval(ping, 30000);
})();
</script>
</body>
</html>