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
<div>IPv4: <span id="ipv4"><?= filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) ? htmlspecialchars($ip, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') : 'определяется…' ?></span></div>
<div>Браузер: <?= htmlspecialchars($agent, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></div></section>
<section class="item"><h2>Текущее время</h2><div class="value"><?= date('H:i:s') ?></div></section>
<section class="item"><h2>Текущая дата и день года</h2><div class="value"><?= date('d.m.Y') ?><br>[<?= (int)date('z') + 1 ?>]</div></section>
<script>
(async function(){
  const out = document.getElementById('ipv4');
  try {
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), 5000);
    const response = await fetch('https://api4.ipify.org?format=json', {cache:'no-store', signal:controller.signal});
    clearTimeout(timer);
    if (!response.ok) throw new Error('IPv4 unavailable');
    const data = await response.json();
    if (/^(?:\\d{1,3}\\.){3}\\d{1,3}$/.test(data.ip || '')) out.textContent = data.ip;
    else throw new Error('Invalid IPv4');
  } catch (e) {
    out.textContent = 'IPv4 недоступен в этой сети';
  }
})();
</script>
</body>
</html>