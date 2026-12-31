<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Jerusalem');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

/* Определяем IP посетителя с учётом Cloudflare. */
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
    if ($remainingBits > 0) {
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
    foreach ($ranges as $range) {
        if (informer_ip_in_cidr($ip, $range)) return true;
    }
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

/*
 * Статистика хранится в локальном PHP-файле без базы данных.
 * Счётчик визитов увеличивается при новом посещении (после 30 минут без активности).
 * Онлайн — браузеры, присылавшие сигнал активности за последние 3 минуты.
 * IP-адреса в файл статистики не записываются.
 */
function informer_update_stats(string $file, string $visitorId, int $now): array {
    $blockedPrefix = "<?php http_response_code(404); exit; ?>\n";
    $handle = @fopen($file, 'c+');
    if ($handle === false) {
        return ['ok' => false, 'online' => null, 'today' => null, 'total' => null];
    }
    if (!flock($handle, LOCK_EX)) {
        fclose($handle);
        return ['ok' => false, 'online' => null, 'today' => null, 'total' => null];
    }

    rewind($handle);
    $stored = stream_get_contents($handle);
    $jsonText = is_string($stored) && str_starts_with($stored, $blockedPrefix)
        ? substr($stored, strlen($blockedPrefix))
        : '';
    $data = json_decode($jsonText, true);
    if (!is_array($data)) $data = [];

    $visitors = is_array($data['visitors'] ?? null) ? $data['visitors'] : [];
    $total = max(0, (int)($data['total'] ?? 0));
    $todayKey = date('Y-m-d', $now);
    $today = ((string)($data['date'] ?? '') === $todayKey)
        ? max(0, (int)($data['today'] ?? 0))
        : 0;

    $visitorKey = hash('sha256', $visitorId);
    $previous = $visitors[$visitorKey] ?? null;
    $lastVisit = is_array($previous) ? (int)($previous['last_visit'] ?? 0) : 0;
    $isNewVisit = $lastVisit <= 0 || ($now - $lastVisit) >= 1800;
    $isNewDay = !is_array($previous) || (string)($previous['day'] ?? '') !== $todayKey;

    if ($isNewVisit) $total++;
    if ($isNewVisit || $isNewDay) $today++;

    $visitors[$visitorKey] = [
        'last_visit' => $isNewVisit ? $now : $lastVisit,
        'last_seen' => $now,
        'day' => $todayKey
    ];

    $online = 0;
    foreach ($visitors as $key => $record) {
        if (!is_array($record)) {
            unset($visitors[$key]);
            continue;
        }
        $lastSeen = (int)($record['last_seen'] ?? 0);
        if ($lastSeen < $now - 3600) {
            unset($visitors[$key]);
            continue;
        }
        if ($lastSeen >= $now - 180) $online++;
    }

    $newData = [
        'total' => $total,
        'date' => $todayKey,
        'today' => $today,
        'visitors' => $visitors
    ];
    $encoded = json_encode($newData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $writeOk = is_string($encoded)
        && ftruncate($handle, 0)
        && rewind($handle)
        && fwrite($handle, $blockedPrefix . $encoded) !== false
        && fflush($handle);

    flock($handle, LOCK_UN);
    fclose($handle);

    if (!$writeOk) return ['ok' => false, 'online' => null, 'today' => null, 'total' => null];
    return ['ok' => true, 'online' => $online, 'today' => $today, 'total' => $total];
}

/* Один идентификатор браузера позволяет не считать каждое обновление страницы новым визитом. */
$cookieName = 'jetcity_informer_id';
$visitorId = (string)($_COOKIE[$cookieName] ?? '');
if (!preg_match('/^[a-f0-9]{32}$/', $visitorId)) {
    try {
        $visitorId = bin2hex(random_bytes(16));
    } catch (Throwable $e) {
        $visitorId = bin2hex(md5(uniqid((string)mt_rand(), true), true));
    }
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    setcookie($cookieName, $visitorId, [
        'expires' => time() + 31536000,
        'path' => '/inf/',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
}

$stats = informer_update_stats(dirname(__DIR__) . '/.jetcity-informer-stats.php', $visitorId, time());

/* Фоновое обновление счётчиков без перезагрузки баннера. */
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

$ip = informer_client_ip();
$agent = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
$browser = 'Неизвестный браузер';
if (preg_match('/Edg\/([0-9.]+)/', $agent, $m)) $browser = 'Edge ' . $m[1];
elseif (preg_match('/Chrome\/([0-9.]+)/', $agent, $m)) $browser = 'Chrome ' . $m[1];
elseif (preg_match('/Firefox\/([0-9.]+)/', $agent, $m)) $browser = 'Firefox ' . $m[1];
elseif (preg_match('/Version\/([0-9.]+).*Safari/', $agent, $m)) $browser = 'Safari ' . $m[1];
elseif (preg_match('/Opera|OPR\/([0-9.]+)/', $agent, $m)) $browser = 'Opera ' . ($m[1] ?? '');

$os = 'Неизвестная система';
if (stripos($agent, 'Android') !== false) $os = 'Android';
elseif (stripos($agent, 'iPhone') !== false || stripos($agent, 'iPad') !== false) $os = 'iOS';
elseif (stripos($agent, 'Windows') !== false) $os = 'Windows';
elseif (stripos($agent, 'Mac OS') !== false || stripos($agent, 'Macintosh') !== false) $os = 'macOS';
elseif (stripos($agent, 'Linux') !== false) $os = 'Linux';

$device = 'Компьютер';
if (preg_match('/Tablet|iPad/i', $agent)) $device = 'Планшет';
elseif (preg_match('/Android|iPhone|Mobile/i', $agent)) $device = 'Мобильное устройство';

function informer_h(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function informer_count($value): string {
    return is_numeric($value) ? number_format((int)$value, 0, '.', ' ') : '—';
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
.banner{display:grid;grid-template-columns:minmax(105px,1fr) repeat(3,minmax(75px,auto));align-items:center;gap:10px;width:100%;min-height:54px;padding:8px 12px;border:1px solid #0645ad;border-radius:12px;background:#fff;color:#0645ad;text-align:left;font:inherit;cursor:pointer;box-shadow:0 1px 4px rgba(0,40,120,.10)}
.banner:focus-visible{outline:3px solid rgba(6,69,173,.3);outline-offset:2px}
.brand{font-size:21px;font-weight:800;letter-spacing:.2px;white-space:nowrap}
.metric{display:flex;min-width:0;flex-direction:column;gap:2px}
.metric-label{color:#5f6f85;font-size:10px;white-space:nowrap}
.metric-value{color:#0645ad;font-size:17px;font-weight:800;line-height:1.1}
.hint{padding:3px 4px 0;color:#6b7280;font-size:10px;text-align:right}
.details{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:7px;margin-top:5px;padding:10px 12px;border:1px solid rgba(6,69,173,.45);border-radius:12px;background:#fff;color:#202938}
.details[hidden]{display:none}
.detail{min-width:0;padding:2px 0}
.detail-label{margin-bottom:2px;color:#64748b;font-size:10px}
.detail-value{overflow-wrap:anywhere;font-size:12px;font-weight:600}
.detail-wide{grid-column:1/-1}
@media(max-width:520px){
 .banner{grid-template-columns:repeat(3,minmax(0,1fr));gap:7px;padding:8px 9px;text-align:center}
 .brand{grid-column:1/-1;font-size:19px}
 .metric{align-items:center}
 .metric-label{font-size:9px}
 .metric-value{font-size:16px}
 .hint{text-align:center}
}
@media(max-width:340px){
 .metric-label{font-size:8px}
 .metric-value{font-size:14px}
 .details{gap:5px;padding:8px}
}
</style>
</head>
<body>
<div class="informer">
    <button class="banner" id="informer-banner" type="button" aria-expanded="false" aria-controls="informer-details">
        <span class="brand">JetCity</span>
        <span class="metric"><span class="metric-label">Сейчас онлайн</span><strong class="metric-value" id="online-count"><?= informer_count($stats['online']) ?></strong></span>
        <span class="metric"><span class="metric-label">Посещений сегодня</span><strong class="metric-value" id="today-count"><?= informer_count($stats['today']) ?></strong></span>
        <span class="metric"><span class="metric-label">Всего посещений</span><strong class="metric-value" id="total-count"><?= informer_count($stats['total']) ?></strong></span>
    </button>
    <div class="hint" id="informer-hint">Нажмите на баннер, чтобы увидеть информацию о соединении</div>

    <section class="details" id="informer-details" hidden aria-live="polite">
        <div class="detail">
            <div class="detail-label">Ваш IP-адрес</div>
            <div class="detail-value" id="informer-ip"><?= informer_h($ip === 'unknown' ? 'Не определён' : $ip) ?></div>
        </div>
        <div class="detail">
            <div class="detail-label">Браузер</div>
            <div class="detail-value"><?= informer_h($browser) ?></div>
        </div>
        <div class="detail">
            <div class="detail-label">Операционная система</div>
            <div class="detail-value"><?= informer_h($os) ?></div>
        </div>
        <div class="detail">
            <div class="detail-label">Тип устройства</div>
            <div class="detail-value"><?= informer_h($device) ?></div>
        </div>
        <div class="detail">
            <div class="detail-label">Местное время (Израиль)</div>
            <div class="detail-value" id="informer-time"><?= date('H:i:s') ?></div>
        </div>
        <div class="detail">
            <div class="detail-label">Дата</div>
            <div class="detail-value" id="informer-date"><?= date('d.m.Y') ?> (день <?= (int)date('z') + 1 ?>)</div>
        </div>
        <div class="detail detail-wide">
            <div class="detail-label">Информация браузера</div>
            <div class="detail-value"><?= informer_h($agent !== '' ? $agent : 'Не определена') ?></div>
        </div>
    </section>
</div>

<script>
(function(){
    var banner = document.getElementById('informer-banner');
    var details = document.getElementById('informer-details');
    var hint = document.getElementById('informer-hint');

    banner.addEventListener('click', function(){
        var willOpen = details.hidden;
        details.hidden = !willOpen;
        banner.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
        hint.textContent = willOpen
            ? 'Нажмите на баннер, чтобы скрыть информацию'
            : 'Нажмите на баннер, чтобы увидеть информацию о соединении';
    });

    function updateClock(){
        var now = new Date();
        var time = new Intl.DateTimeFormat('ru-RU', {
            timeZone:'Asia/Jerusalem', hour:'2-digit', minute:'2-digit', second:'2-digit', hour12:false
        }).format(now);
        var dateParts = new Intl.DateTimeFormat('ru-RU', {
            timeZone:'Asia/Jerusalem', day:'2-digit', month:'2-digit', year:'numeric'
        }).format(now);
        var dayOfYear = Math.floor((Date.UTC(
            Number(new Intl.DateTimeFormat('en-US',{timeZone:'Asia/Jerusalem',year:'numeric'}).format(now)),
            Number(new Intl.DateTimeFormat('en-US',{timeZone:'Asia/Jerusalem',month:'numeric'}).format(now)) - 1,
            Number(new Intl.DateTimeFormat('en-US',{timeZone:'Asia/Jerusalem',day:'numeric'}).format(now))
        ) - Date.UTC(
            Number(new Intl.DateTimeFormat('en-US',{timeZone:'Asia/Jerusalem',year:'numeric'}).format(now)),0,0
        )) / 86400000);
        document.getElementById('informer-time').textContent = time;
        document.getElementById('informer-date').textContent = dateParts + ' (день ' + dayOfYear + ')';
    }
    updateClock();
    setInterval(updateClock, 1000);

    function updateCounts(data){
        if (!data || !data.ok) return;
        document.getElementById('online-count').textContent = Number(data.online).toLocaleString('ru-RU');
        document.getElementById('today-count').textContent = Number(data.today).toLocaleString('ru-RU');
        document.getElementById('total-count').textContent = Number(data.total).toLocaleString('ru-RU');
    }
    function ping(){
        fetch(window.location.pathname + '?ping=1&_=' + Date.now(), {
            method:'GET',
            cache:'no-store',
            credentials:'same-origin'
        }).then(function(response){
            if (!response.ok) throw new Error('Informer update failed');
            return response.json();
        }).then(updateCounts).catch(function(){});
    }
    window.setInterval(ping, 60000);

    // Резервное получение внешнего IPv4, как в предыдущей версии информера.
    fetch('https://api4.ipify.org?format=json', {cache:'no-store'})
        .then(function(response){
            if (!response.ok) throw new Error('IPv4 unavailable');
            return response.json();
        })
        .then(function(data){
            var value = String((data && data.ip) || '').trim();
            if (!/^[0-9]{1,3}(\.[0-9]{1,3}){3}$/.test(value)) return;
            var parts = value.split('.');
            if (parts.some(function(part){ return Number(part) > 255; })) return;
            document.getElementById('informer-ip').textContent = value;
        })
        .catch(function(){});
})();
</script>
</body>
</html>
