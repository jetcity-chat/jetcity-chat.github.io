<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Jerusalem');

const INFORMER_ONLINE_WINDOW = 90;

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

    $ip = informer_client_ip();
    return [
        'ip' => $ip,
        'browser' => $browser,
        'os' => $os,
        'device' => $device,
        // The same public IP and browser user-agent produce one online entry.
        'fingerprint' => hash('sha256', $ip . "\0" . $agent)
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

function informer_read_file_data(string $file): array {
    $handle = @fopen($file, 'c+');
    if ($handle === false) return [];
    if (!flock($handle, LOCK_SH)) {
        fclose($handle);
        return [];
    }
    rewind($handle);
    $stored = stream_get_contents($handle);
    flock($handle, LOCK_UN);
    fclose($handle);

    $prefix = "<?php http_response_code(404); exit; ?>\n";
    $json = is_string($stored) && str_starts_with($stored, $prefix)
        ? substr($stored, strlen($prefix))
        : '';
    $data = json_decode($json, true);
    return is_array($data) ? $data : [];
}

function informer_read_online(string $file, int $now): array {
    $data = informer_read_file_data($file);
    $online = is_array($data['online'] ?? null) ? $data['online'] : [];
    $active = [];
    foreach ($online as $record) {
        if (!is_array($record)) continue;
        $lastSeen = (int)($record['last_seen'] ?? 0);
        if ($lastSeen >= $now - INFORMER_ONLINE_WINDOW) {
            $record['last_seen'] = $lastSeen;
            $active[] = $record;
        }
    }
    usort($active, static function($a, $b) {
        return (int)($b['last_seen'] ?? 0) <=> (int)($a['last_seen'] ?? 0);
    });
    $todayKey = date('Y-m-d', $now);
    $daily = is_array($data['daily_ips'] ?? null) && (string)($data['daily_date'] ?? '') === $todayKey
        ? $data['daily_ips']
        : [];
    $newIps = [];
    foreach ($daily as $record) {
        if (!is_array($record)) continue;
        $newIps[] = $record;
    }
    usort($newIps, static function($a, $b) {
        return (int)($b['first_seen'] ?? 0) <=> (int)($a['first_seen'] ?? 0);
    });
    return [
        'ok' => true,
        'online' => count($active),
        'visitors' => $active,
        'new_ips_today' => $newIps
    ];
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

    // Keep only the small counters needed for visit totals; old visitor profiles are discarded.
    $visitIds = is_array($data['visit_ids'] ?? null)
        ? $data['visit_ids']
        : (is_array($data['visitors'] ?? null) ? $data['visitors'] : []);

    $total = max(0, (int)($data['total'] ?? 0));
    $todayKey = date('Y-m-d', $now);
    $today = ((string)($data['date'] ?? '') === $todayKey)
        ? max(0, (int)($data['today'] ?? 0))
        : 0;

    $visitorKey = hash('sha256', $visitorId);
    $previous = $visitIds[$visitorKey] ?? null;
    $lastVisit = is_array($previous) ? (int)($previous['last_visit'] ?? 0) : 0;
    $isNewVisit = $lastVisit <= 0 || ($now - $lastVisit) >= 1800;
    $isNewDay = !is_array($previous) || (string)($previous['day'] ?? '') !== $todayKey;

    if ($isNewVisit) $total++;
    if ($isNewVisit || $isNewDay) $today++;

    $visitIds[$visitorKey] = [
        'last_visit' => $isNewVisit ? $now : $lastVisit,
        'day' => $todayKey
    ];

    // Discard stale online entries and merge repeated cookies/devices with the same IP + user-agent.
    $online = is_array($data['online'] ?? null) ? $data['online'] : [];
    foreach ($online as $key => $record) {
        if (!is_array($record) || (int)($record['last_seen'] ?? 0) < $now - INFORMER_ONLINE_WINDOW) {
            unset($online[$key]);
        }
    }

    $fingerprint = (string)($info['fingerprint'] ?? hash('sha256', (string)($info['ip'] ?? 'unknown')));
    $online[$fingerprint] = [
        'ip' => (string)($info['ip'] ?? 'unknown'),
        'browser' => (string)($info['browser'] ?? 'Неизвестный браузер'),
        'os' => (string)($info['os'] ?? 'Неизвестная система'),
        'device' => (string)($info['device'] ?? 'Неизвестное устройство'),
        'last_seen' => $now
    ];

    // Record one entry per distinct public IP for the current Israel calendar day.
    $dailyIps = ((string)($data['daily_date'] ?? '') === $todayKey && is_array($data['daily_ips'] ?? null))
        ? $data['daily_ips']
        : [];
    $ip = (string)($info['ip'] ?? 'unknown');
    if ($ip !== 'unknown' && filter_var($ip, FILTER_VALIDATE_IP)) {
        $ipKey = hash('sha256', $ip);
        if (!isset($dailyIps[$ipKey])) {
            $dailyIps[$ipKey] = [
                'ip' => $ip,
                'first_seen' => $now,
                'browser' => (string)($info['browser'] ?? 'Неизвестный браузер'),
                'os' => (string)($info['os'] ?? 'Неизвестная система'),
                'device' => (string)($info['device'] ?? 'Неизвестное устройство')
            ];
        }
    }
    if (count($dailyIps) > 2000) {
        uasort($dailyIps, static function($a, $b) {
            return (int)($a['first_seen'] ?? 0) <=> (int)($b['first_seen'] ?? 0);
        });
        $dailyIps = array_slice($dailyIps, -2000, null, true);
    }

    // Limit the visit-counter cookie index so the stats file does not grow without bound.
    if (count($visitIds) > 5000) {
        uasort($visitIds, static function($a, $b) {
            return (int)($b['last_visit'] ?? 0) <=> (int)($a['last_visit'] ?? 0);
        });
        $visitIds = array_slice($visitIds, 0, 5000, true);
    }

    $newData = [
        'total' => $total,
        'date' => $todayKey,
        'today' => $today,
        'visit_ids' => $visitIds,
        'online' => $online,
        'daily_date' => $todayKey,
        'daily_ips' => $dailyIps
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

    $onlineVisitors = array_values($online);
    usort($onlineVisitors, static function($a, $b) {
        return (int)($b['last_seen'] ?? 0) <=> (int)($a['last_seen'] ?? 0);
    });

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

function informer_format_count($value): string {
    return is_numeric($value) ? number_format((int)$value, 0, '.', ' ') : '—';
}
?>