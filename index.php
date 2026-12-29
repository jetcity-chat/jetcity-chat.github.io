<?php
declare(strict_types=1);
date_default_timezone_set('Asia/Jerusalem');
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
$ip = $_SERVER['REMOTE_ADDR'] ?? '';
$agent = $_SERVER['HTTP_USER_AGENT'] ?? '';
$ipv4 = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) ? $ip : 'нет IPv4';
$browser = 'Неизвестный браузер';
if (preg_match('/Edg\\/([0-9.]+)/', $agent, $m)) $browser = 'Edge ' . $m[1];
elseif (preg_match('/Chrome\\/([0-9.]+)/', $agent, $m)) $browser = 'Chrome ' . $m[1];
elseif (preg_match('/Firefox\\/([0-9.]+)/', $agent, $m)) $browser = 'Firefox ' . $m[1];
elseif (preg_match('/Version\\/([0-9.]+).*Safari/', $agent, $m)) $browser = 'Safari ' . $m[1];
$os = 'устройство';
if (stripos($agent, 'Android') !== false) $os = 'Android';
elseif (stripos($agent, 'iPhone') !== false || stripos($agent, 'iPad') !== false) $os = 'iOS';
elseif (stripos($agent, 'Windows') !== false) $os = 'Windows';
elseif (stripos($agent, 'Linux') !== false) $os = 'Linux';
?>
<!doctype html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Информер JetCity</title>
<style>
*{box-sizing:border-box}
body{margin:0;padding:3px;background:transparent;color:#0645ad;font:12px Arial,sans-serif}
.panel{width:100%;padding:5px 7px;border:1px solid #0645ad;border-radius:12px;background:#fff;color:#111;line-height:1.25}
.line{display:flex;align-items:center;gap:5px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;padding:2px 0}
.line+ .line{border-top:1px solid #d4d8e0}
.symbol{width:15px;flex:0 0 15px;color:#0645ad;font-size:13px;text-align:center}
b{color:#0645ad}
</style>
</head>
<body>
<div class="panel">
<div class="line"><span class="symbol">▣</span><span><b>IP:</b> <?= htmlspecialchars($ipv4, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span></div>
<div class="line"><span class="symbol">◎</span><span><b>Браузер:</b> <?= htmlspecialchars($browser . ' (' . $os . ')', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span></div>
<div class="line"><span class="symbol">◷</span><span><b>Время:</b> <?= date('H:i:s') ?>　<b>Дата:</b> <?= date('d.m.Y') ?> (<?= (int)date('z') + 1 ?>)</span></div>
</div>
</body>
</html>