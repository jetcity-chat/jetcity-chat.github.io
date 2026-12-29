<?php
declare(strict_types=1);
date_default_timezone_set('Asia/Jerusalem');
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

/* Тот же безопасный алгоритм определения IP, что и в гостевой JetCity. */
function informer_ip_in_cidr($ip, $cidr){
    $parts = explode('/', (string)$cidr, 2);
    if (count($parts) !== 2) return false;
    $address = @inet_pton((string)$ip);
    $network = @inet_pton($parts[0]);
    if ($address === false || $network === false || strlen($address) !== strlen($network)) return false;
    $bits = (int)$parts[1];
    $maxBits = strlen($address) * 8;
    if ($bits < 0 || $bits > $maxBits) return false;
    $wholeBytes = intdiv($bits, 8);
    $remainingBits = $bits % 8;
    if ($wholeBytes > 0 && substr($address, 0, $wholeBytes) !== substr($network, 0, $wholeBytes)) return false;
    if ($remainingBits > 0){
        $mask = (0xff << (8 - $remainingBits)) & 0xff;
        if ((ord($address[$wholeBytes]) & $mask) !== (ord($network[$wholeBytes]) & $mask)) return false;
    }
    return true;
}
function informer_is_cloudflare_ip($ip){
    static $ranges = [
        '103.21.244.0/22','103.22.200.0/22','103.31.4.0/22','104.16.0.0/13',
        '104.24.0.0/14','108.162.192.0/18','131.0.72.0/22','141.101.64.0/18',
        '162.158.0.0/15','172.64.0.0/13','173.245.48.0/20','188.114.96.0/20',
        '190.93.240.0/20','197.234.240.0/22','198.41.128.0/17',
        '2400:cb00::/32','2606:4700::/32','2803:f800::/32','2405:b500::/32',
        '2405:8100::/32','2a06:98c0::/29','2c0f:f248::/32'
    ];
    if (!filter_var((string)$ip, FILTER_VALIDATE_IP)) return false;
    foreach ($ranges as $range) if (informer_ip_in_cidr($ip, $range)) return true;
    return false;
}
function informer_client_ip(){
    $remote = trim((string)($_SERVER['REMOTE_ADDR'] ?? ''));
    if (!filter_var($remote, FILTER_VALIDATE_IP)) return 'unknown';
    if (informer_is_cloudflare_ip($remote)) {
        $pseudo = trim((string)($_SERVER['HTTP_CF_PSEUDO_IPV4'] ?? ''));
        if (filter_var($pseudo, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) return $pseudo;
        $visitor = trim((string)($_SERVER['HTTP_CF_CONNECTING_IP'] ?? ''));
        if (filter_var($visitor, FILTER_VALIDATE_IP)) return $visitor;
    }
    return $remote;
}
$ip = informer_client_ip();
$agent = $_SERVER['HTTP_USER_AGENT'] ?? '';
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
<div class="line"><span class="symbol">▣</span><span><b>IP:</b> <span id="informer-ip"><?= htmlspecialchars($ip === 'unknown' ? 'не определён' : $ip, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span></span></div>
<div class="line"><span class="symbol">◎</span><span><b>Браузер:</b> <?= htmlspecialchars($browser . ' (' . $os . ')', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span></div>
<div class="line"><span class="symbol">◷</span><span><b>Время:</b> <?= date('H:i:s') ?>　<b>Дата:</b> <?= date('d.m.Y') ?> (<?= (int)date('z') + 1 ?>)</span></div>
</div>
<script>
(function(){
  // Тот же способ получения IPv4, что используется в форме гостевой JetCity.
  var ipNode = document.getElementById('informer-ip');
  if (!ipNode) return;
  fetch('https://api4.ipify.org?format=json', {cache:'no-store'})
    .then(function(response){
      if (!response.ok) throw new Error('IPv4 unavailable');
      return response.json();
    })
    .then(function(data){
      var ip = String((data && data.ip) || '').trim();
      if (!/^[0-9]{1,3}([.][0-9]{1,3}){3}$/.test(ip)) return;
      var parts = ip.split('.');
      if (parts.some(function(part){ return Number(part) > 255; })) return;
      ipNode.textContent = ip;
    })
    .catch(function(){});
})();
</script>
</body>
</html>