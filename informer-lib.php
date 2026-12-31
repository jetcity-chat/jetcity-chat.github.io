<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Jerusalem');

function informer_ip_in_cidr($ip, $cidr): bool {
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

function informer_is_cloudflare_ip($ip): bool {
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

function informer_client_ip(): string {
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

function informer_client_info(): array {
    $agent = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
    $browser = 'Неизвестный браузер';
    if (preg_match('/Edg\/([0-9.]+)/', $agent, $m)) $browser = 'Edge ' . $m[1];
    elseif (preg_match('/OPR\/([0-9.]+)/', $agent, $m)) $browser = 'Opera ' . $m[1];
    elseif (preg_match('/Opera\/([0-9.]+)/', $agent, $m)) $browser = 'Opera ' . $m[1];
    elseif (preg_match('/Firefox\/([0-9.]+)/', $agent, $m)) $browser = 'Firefox ' . $m[1];
    elseif (preg_match('/Version\/([0-9.]+).*Safari/', $agent, $m)) $browser = 'Safari ' . $m[1];
    elseif (preg_match('/Chrome\/([0-9.]+)/', $agent, $m)) $browser = 'Chrome ' . $m[1];

    $os = 'Неизвестная система';
    if (stripos($agent, 'Android') !== false) $os = 'Android';
    elseif (stripos($agent, 'iPhone') !== false || stripos($agent, 'iPad') !== false) $os = 'iOS';
    elseif (stripos($agent, 'Windows') !== false) $os = 'Windows';
    elseif (stripos($agent, 'Mac OS') !== false || stripos($agent, 'Macintosh') !== false) $os = 'macOS';
    elseif (stripos($agent, 'Linux') !== false) $os = 'Linux';

    $device = 'Компьютер';
    if (preg_match('/Tablet|iPad/i', $agent)) $device = 'Планшет';
    elseif (preg_match('/Android|iPhone|Mobile/i', $agent)) $device = 'Мобильное устройство';

    return [
        'ip' => informer_client_ip(),
        'browser' => $browser,
        'os' => $os,
        'device' => $device
    ];
}

function informer_visitor_id(): string {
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
    return $visitorId;
}

function informer_update_stats(string $file, string $visitorId, int $now, array $info): array {
    $blockedPrefix = "<?php http_response_code(404); exit; ?>\n";
    $empty = ['ok' => false, 'online' => null, 'today' => null, 'total' => null, 'visitors' => []];

    $handle = @fopen($file, 'c+');
    if ($handle === false) return $empty;
    if (!flock($handle, LOCK_EX)) {
        fclose($handle);
        return $empty;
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
        'day' => $todayKey,
        'ip' => informer_mask_ip((string)($info['ip'] ?? 'unknown')),
        'browser' => (string)($info['browser'] ?? 'Неизвестный браузер'),
        'os' => (string)($info['os'] ?? 'Неизвестная система'),
        'device' => (string)($info['device'] ?? 'Неизвестное устройство')
    ];

    $onlineVisitors = [];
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
        if ($lastSeen >= $now - 180) {
            $onlineVisitors[] = [
                'ip' => (string)($record['ip'] ?? 'unknown'),
                'browser' => (string)($record['browser'] ?? 'Неизвестный браузер'),
                'os' => (string)($record['os'] ?? 'Неизвестная система'),
                'device' => (string)($record['device'] ?? 'Неизвестное устройство'),
                'last_seen' => $lastSeen
            ];
        }
    }

    usort($onlineVisitors, static function($a, $b) {
        return ($b['last_seen'] ?? 0) <=> ($a['last_seen'] ?? 0);
    });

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

    if (!$writeOk) return $empty;
    return [
        'ok' => true,
        'online' => count($onlineVisitors),
        'today' => $today,
        'total' => $total,
        'visitors' => $onlineVisitors
    ];
}

function informer_h(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function informer_mask_ip(string $ip): string {
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
        $parts = explode('.', $ip);
        return $parts[0] . '.' . $parts[1] . '.*.*';
    }
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
        $parts = explode(':', $ip);
        $visible = array_slice($parts, 0, 2);
        return implode(':', $visible) . ':…';
    }
    return 'Не определён';
}

function informer_format_count($value): string {
    return is_numeric($value) ? number_format((int)$value, 0, '.', ' ') : '—';
}
?>