<?php
declare(strict_types=1);
require_once __DIR__ . '/informer-lib.php';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

$statsFile = dirname(__DIR__) . '/.jetcity-informer-stats.php';
$payload = informer_read_online($statsFile, time());
$returnUrl = '/';
if (isset($_GET['return'])) {
    $candidate = (string)$_GET['return'];
    $parts = parse_url($candidate);
    $currentHost = (string)($_SERVER['HTTP_HOST'] ?? '');
    if (is_array($parts) && isset($parts['host']) && strcasecmp((string)$parts['host'], $currentHost) === 0) {
        $returnUrl = $candidate;
    } elseif (is_array($parts) && !isset($parts['host']) && str_starts_with($candidate, '/')) {
        $returnUrl = $candidate;
    }
}

function informer_online_payload(array $stats): array {
    $rows = [];
    foreach (($stats['visitors'] ?? []) as $visitor) {
        $rows[] = [
            'ip' => (string)($visitor['ip'] ?? 'Не определён'),
            'browser' => (string)($visitor['browser'] ?? 'Неизвестный браузер'),
            'os' => (string)($visitor['os'] ?? 'Неизвестная система'),
            'device' => (string)($visitor['device'] ?? 'Неизвестное устройство'),
            'last_seen' => date('H:i:s', (int)($visitor['last_seen'] ?? time()))
        ];
    }
    $dailyRows = [];
    foreach (($stats['new_ips_today'] ?? []) as $visitor) {
        $dailyRows[] = [
            'ip' => (string)($visitor['ip'] ?? 'Не определён'),
            'first_seen' => date('H:i:s', (int)($visitor['first_seen'] ?? time())),
            'browser' => (string)($visitor['browser'] ?? 'Неизвестный браузер'),
            'os' => (string)($visitor['os'] ?? 'Неизвестная система'),
            'device' => (string)($visitor['device'] ?? 'Неизвестное устройство')
        ];
    }
    return [
        'ok' => true,
        'online' => count($rows),
        'visitors' => $rows,
        'new_ips_today' => $dailyRows
    ];
}

if (isset($_GET['data'])) {
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode(informer_online_payload($payload), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
$payload = informer_online_payload($payload);
?>
<!doctype html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="theme-color" content="#0645ad">
<title>JetCity — кто онлайн</title>
<style>
*{box-sizing:border-box}
body{margin:0;padding:16px;background:#f3f6fb;color:#172033;font:14px Arial,sans-serif}
.page{width:min(900px,100%);margin:0 auto}
.top{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:18px}
.brand{color:#0645ad;font-size:26px;font-weight:800}
.back{display:inline-block;padding:9px 13px;border:1px solid #0645ad;border-radius:10px;color:#0645ad;text-decoration:none;font-weight:700;background:#fff}
h1{margin:0 0 6px;font-size:24px}
.subtitle{margin:0 0 18px;color:#64748b}
.summary{display:flex;align-items:center;gap:10px;margin-bottom:14px;padding:13px 15px;border:1px solid #cbd8eb;border-radius:13px;background:#fff}
.dot{width:10px;height:10px;border-radius:50%;background:#16a34a;box-shadow:0 0 0 4px #dcfce7}
.summary strong{color:#0645ad;font-size:22px}
.list{display:grid;gap:10px}
.visitor{padding:14px;border:1px solid #d7e0ed;border-radius:13px;background:#fff;box-shadow:0 2px 6px rgba(20,50,90,.04)}
.visitor-head{display:flex;justify-content:space-between;align-items:center;gap:10px;margin-bottom:10px}
.visitor-name{color:#0645ad;font-weight:800}
.visitor-time{color:#64748b;font-size:12px;white-space:nowrap}
.fields{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:9px}
.field-label{display:block;margin-bottom:3px;color:#64748b;font-size:11px}
.field-value{overflow-wrap:anywhere;font-weight:600}
.empty{padding:26px;border:1px dashed #cbd5e1;border-radius:13px;background:#fff;color:#64748b;text-align:center}
.daily-section{margin-top:28px}.daily-section h2{margin:0 0 6px;font-size:21px}.notice{margin-top:16px;color:#64748b;font-size:11px;line-height:1.45}
@media(max-width:520px){body{padding:10px}.fields{grid-template-columns:1fr 1fr}h1{font-size:21px}}
</style>
</head>
<body>
<main class="page">
    <div class="top">
        <div class="brand">JetCity</div>
        <a class="back" href="https://jetcity-chat.github.io/">← На главную сайта</a>
    </div>
    <h1>Сейчас в чате</h1>
    <p class="subtitle">Показываются только активные посетители. Обновите страницу, чтобы увидеть изменения.</p>
    <div class="summary"><span class="dot"></span><span>Сейчас онлайн: <strong id="online-total"><?= (int)$payload['online'] ?></strong></span></div>
    <div class="list" id="online-list">
        <?php if (!$payload['visitors']): ?>
            <div class="empty">Сейчас никого нет онлайн.</div>
        <?php else: ?>
            <?php foreach ($payload['visitors'] as $visitor): ?>
                <article class="visitor">
                    <div class="visitor-head">
                        <span class="visitor-name">Посетитель</span>
                        <span class="visitor-time">Активность: <?= informer_h($visitor['last_seen']) ?></span>
                    </div>
                    <div class="fields">
                        <div><span class="field-label">Полный IP</span><span class="field-value"><?= informer_h($visitor['ip']) ?></span></div>
                        <div><span class="field-label">Устройство</span><span class="field-value"><?= informer_h($visitor['device']) ?></span></div>
                        <div><span class="field-label">Браузер</span><span class="field-value"><?= informer_h($visitor['browser']) ?></span></div>
                        <div><span class="field-label">Операционная система</span><span class="field-value"><?= informer_h($visitor['os']) ?></span></div>
                    </div>
                </article>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
    <section class="daily-section">
        <h2>Новые IP за сегодня</h2>
        <p class="subtitle">Уникальные IP-адреса, впервые замеченные сегодня.</p>
        <div class="summary"><span>Новых IP сегодня: <strong id="daily-total"><?= count($payload['new_ips_today']) ?></strong></span></div>
        <div class="list" id="daily-list">
            <?php if (!$payload['new_ips_today']): ?>
                <div class="empty">Сегодня новых IP пока нет.</div>
            <?php else: ?>
                <?php foreach ($payload['new_ips_today'] as $visitor): ?>
                    <article class="visitor">
                        <div class="visitor-head">
                            <span class="visitor-name">Новый IP</span>
                            <span class="visitor-time">Первое посещение: <?= informer_h($visitor['first_seen']) ?></span>
                        </div>
                        <div class="fields">
                            <div><span class="field-label">Полный IP</span><span class="field-value"><?= informer_h($visitor['ip']) ?></span></div>
                            <div><span class="field-label">Устройство</span><span class="field-value"><?= informer_h($visitor['device']) ?></span></div>
                            <div><span class="field-label">Браузер</span><span class="field-value"><?= informer_h($visitor['browser']) ?></span></div>
                            <div><span class="field-label">Операционная система</span><span class="field-value"><?= informer_h($visitor['os']) ?></span></div>
                        </div>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </section>
    <p class="notice">Неактивные записи удаляются из онлайн-списка через 90 секунд без сигнала. Список новых IP ведётся за текущий день и сбрасывается в полночь по времени Израиля. Полные IP видны всем, у кого есть адрес этой страницы.</p>
</main>
<script>
(function(){
    var list = document.getElementById('online-list');
    var total = document.getElementById('online-total');

    function makeField(label, value){
        var wrap = document.createElement('div');
        var l = document.createElement('span');
        var v = document.createElement('span');
        l.className = 'field-label';
        l.textContent = label;
        v.className = 'field-value';
        v.textContent = value;
        wrap.appendChild(l);
        wrap.appendChild(v);
        return wrap;
    }

    function render(data){
        if (!data || !data.ok) return;
        total.textContent = String(data.online);
        list.replaceChildren();
        if (!data.visitors || !data.visitors.length) {
            var empty = document.createElement('div');
            empty.className = 'empty';
            empty.textContent = 'Сейчас никого нет онлайн.';
            list.appendChild(empty);
            return;
        }
        data.visitors.forEach(function(visitor){
            var card = document.createElement('article');
            card.className = 'visitor';
            var head = document.createElement('div');
            head.className = 'visitor-head';
            var name = document.createElement('span');
            name.className = 'visitor-name';
            name.textContent = 'Посетитель';
            var time = document.createElement('span');
            time.className = 'visitor-time';
            time.textContent = 'Активность: ' + visitor.last_seen;
            head.appendChild(name);
            head.appendChild(time);
            var fields = document.createElement('div');
            fields.className = 'fields';
            fields.appendChild(makeField('Полный IP', visitor.ip));
            fields.appendChild(makeField('Устройство', visitor.device));
            fields.appendChild(makeField('Браузер', visitor.browser));
            fields.appendChild(makeField('Операционная система', visitor.os));
            card.appendChild(head);
            card.appendChild(fields);
            list.appendChild(card);
        });
    }


})();
</script>
</body>
</html>