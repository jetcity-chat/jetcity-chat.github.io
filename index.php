<?php
declare(strict_types=1);
date_default_timezone_set('Asia/Jerusalem');
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
$ip = $_SERVER['REMOTE_ADDR'] ?? 'не определён';
$agent = $_SERVER['HTTP_USER_AGENT'] ?? 'не определён';
?>
<!doctype html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Информер JetCity</title>
<style>
*{box-sizing:border-box}
body{margin:0;padding:12px;background:#fff;color:#0645ad;font:16px Arial,sans-serif}
.item{margin:0 0 12px;padding:12px 14px;border:1px solid #d8d8d8;border-radius:12px;overflow-wrap:anywhere}
h2{font-size:18px;margin:0 0 10px}
.value{color:#a52a2a;line-height:1.5}
</style>
</head>
<body>
<section class="item"><h2>Ваш IP и браузер</h2>
<div>IP: <?= htmlspecialchars($ip, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></div>
<div>Браузер: <?= htmlspecialchars($agent, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></div></section>
<section class="item"><h2>Текущее время</h2><div class="value"><?= date('H:i:s') ?></div></section>
<section class="item"><h2>Текущая дата и день года</h2><div class="value"><?= date('d.m.Y') ?><br>[<?= (int)date('z') + 1 ?>]</div></section>
</body>
</html>