<?php
declare(strict_types=1);

function client_ip(): string
{
    return (string)($_SERVER['REMOTE_ADDR'] ?? 'cli');
}

/** Güvenlik olayı günlüğü (JSON satırı). Şifre, token ve e-posta yazılmaz. */
function sec_log(string $event, array $ctx = []): void
{
    if (!is_dir(LOG_DIR) && !@mkdir(LOG_DIR, 0770, true) && !is_dir(LOG_DIR)) {
        error_log('Security log directory is not writable.');
        return;
    }
    $row = [
        'at'    => date(DATE_ATOM),
        'event' => $event,
        'ip'    => client_ip(),
        'path'  => substr((string)parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH), 0, 200),
        ...$ctx,
    ];
    $line = json_encode($row, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) . "\n";
    $file = LOG_DIR . '/security.log';
    if (is_file($file) && (int)@filesize($file) > LOG_MAX_BYTES) {
        @rename($file, $file . '.1'); // tek yedek; günlük disk dolduramaz
    }
    if (@file_put_contents($file, $line, FILE_APPEND | LOCK_EX) === false) {
        error_log('Security log write failed: ' . $event);
    }
}

function rate_key(string $name, string $value): string
{
    return $name . ':' . hash('sha256', $value);
}

/**
 * Tüm kovaları tek kilit altında denetler ve denemeyi kaydeder. Kayıt,
 * doğrulamadan önce yapıldığı için paralel istekler sınırı aşamaz.
 *
 * @param array<string,int> $limits kova => izin verilen deneme
 */
function rate_take(PDO $pdo, array $limits, int $window): bool
{
    return tx($pdo, static function (PDO $db) use ($limits, $window): bool {
        $now = time();
        $db->prepare('DELETE FROM rate_events WHERE at < ?')->execute([$now - 86400]);
        $count = $db->prepare('SELECT COUNT(*) FROM rate_events WHERE bucket=? AND at > ?');
        foreach ($limits as $bucket => $max) {
            $count->execute([$bucket, $now - $window]);
            $used = (int)$count->fetchColumn();
            $count->closeCursor();
            if ($used >= $max) {
                return false;
            }
        }
        $add = $db->prepare('INSERT INTO rate_events(bucket, at) VALUES(?, ?)');
        foreach (array_keys($limits) as $bucket) {
            $add->execute([$bucket, $now]);
        }
        return true;
    });
}

function rate_clear(PDO $pdo, array $buckets): void
{
    $st = $pdo->prepare('DELETE FROM rate_events WHERE bucket=?');
    foreach ($buckets as $b) {
        $st->execute([$b]);
    }
}

/** @return list<string> çeviri anahtarları */
function password_errors(string $p, string $email = ''): array
{
    $common = ['password', 'password1', '12345678', '123456789', '1234567890', 'qwerty123', 'qwertyuiop',
        '11111111', '00000000', 'iloveyou', 'sifre123', 'şifre123', 'parola123', 'admin123', 'abc12345', '87654321'];
    $lower = mb_strtolower($p);
    $isCommon = in_array($lower, $common, true) || ($email !== '' && $lower === mb_strtolower($email));
    return array_keys(array_filter([
        'err.password_short'  => mb_strlen($p) < 8,
        'err.password_long'   => strlen($p) > 72,
        'err.password_common' => $isCommon,
    ]));
}

function is_https(): bool
{
    $v = strtolower((string)($_SERVER['HTTPS'] ?? ''));
    return FORCE_HTTPS || ($v !== '' && $v !== 'off');
}

function send_security_headers(): void
{
    header_remove('X-Powered-By');
    $nonce = base64_encode(random_bytes(16));
    $GLOBALS['CSP_NONCE'] = $nonce;
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: no-referrer');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()');
    header('Cross-Origin-Opener-Policy: same-origin');
    header('Cross-Origin-Resource-Policy: same-origin');
    header('Cache-Control: no-store');
    header("Content-Security-Policy: default-src 'self'; script-src 'self' 'nonce-{$nonce}'; "
        . "style-src 'self'; img-src 'self' data:; object-src 'none'; base-uri 'self'; "
        . "form-action 'self'; frame-ancestors 'none'");
    if (is_https()) {
        header('Strict-Transport-Security: max-age=31536000');
    }
}

function start_secure_session(): void
{
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.gc_probability', '1');
    ini_set('session.gc_divisor', '100');
    ini_set('session.gc_maxlifetime', (string)SESSION_IDLE_SECONDS);
    session_name('bilet_sid');
    session_set_cookie_params([
        'lifetime' => 0, 'path' => '/', 'secure' => is_https(), 'httponly' => true, 'samesite' => 'Lax',
    ]);
    session_start();
    $now = time();
    $idle = $now - (int)($_SESSION['seen_at'] ?? $now) > SESSION_IDLE_SECONDS;
    $old = $now - (int)($_SESSION['login_at'] ?? $now) > SESSION_ABSOLUTE_SECONDS;
    if ($idle || $old) {
        $_SESSION = [];
        session_regenerate_id(true);
    }
    $_SESSION['seen_at'] = $now;
}
