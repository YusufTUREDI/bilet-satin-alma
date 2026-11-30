<?php
declare(strict_types=1);

/** Kullanıcıya gösterilebilir hata; mesaj bir çeviri anahtarıdır. */
final class DomainError extends RuntimeException
{
    public function __construct(public readonly string $key, public readonly array $params = [])
    {
        parent::__construct($key);
    }
}

function e(string|int|float|null $s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function script_nonce_attr(): string
{
    return 'nonce="' . e($GLOBALS['CSP_NONCE'] ?? '') . '"';
}

function url(string $page, array $query = []): string
{
    $path = $page === '' ? BASE_URL . '/' : PAGES_URL . '/' . $page . '.php';
    return $query ? $path . '?' . http_build_query($query) : $path;
}

function redirect(string $path): never
{
    header('Location: ' . $path, true, 303);
    exit;
}

/** Dizi, geçersiz UTF-8 ve kontrol karakterlerini eler. */
function input_str(array $src, string $key, int $max = 500): string
{
    $v = $src[$key] ?? '';
    if (!is_string($v) || !mb_check_encoding($v, 'UTF-8')) {
        return '';
    }
    $clean = preg_replace('/[\x00-\x1F\x7F]/u', '', $v) ?? '';
    return mb_substr(trim($clean), 0, $max);
}

/** Şifre: kırpılmaz, dizi kabul edilmez. */
function input_password(array $src, string $key): string
{
    $v = $src[$key] ?? '';
    return is_string($v) && strlen($v) <= 1000 ? $v : '';
}

function input_int(array $src, string $key, int $default = 0): int
{
    $v = $src[$key] ?? null;
    return (is_string($v) && preg_match('/^\d{1,9}$/D', $v)) ? (int)$v : $default;
}

/** "299", "299,90", "1.299,90", "299.90" => kuruş. */
function parse_money(string $s): ?int
{
    $s = str_replace([' ', "\u{00A0}"], '', $s);
    if (preg_match('/^\d{1,3}(\.\d{3})+(,\d{1,2})?$/D', $s)) {
        $s = str_replace('.', '', $s);
    }
    if (!preg_match('/^(\d{1,7})(?:[.,](\d{1,2}))?$/D', $s, $m)) {
        return null;
    }
    $cents = (int)$m[1] * 100 + (int)str_pad($m[2] ?? '0', 2, '0');
    return $cents <= MAX_PRICE_CENTS ? $cents : null;
}

function parse_strict(string $format, string $s): ?DateTimeImmutable
{
    $d = DateTimeImmutable::createFromFormat('!' . $format, $s);
    return ($d && $d->format($format) === $s) ? $d : null;
}

function parse_date(string $s): ?DateTimeImmutable
{
    return parse_strict('Y-m-d', $s);
}

function parse_datetime(string $s): ?DateTimeImmutable
{
    return parse_strict('Y-m-d H:i', str_replace('T', ' ', $s));
}

/** Türkçe i/İ/ı/I farkını yok sayan karşılaştırma anahtarı. */
function city_key(string $s): string
{
    return mb_strtolower(strtr($s, ['İ' => 'i', 'I' => 'i', 'ı' => 'i']), 'UTF-8');
}

/** "istanbul" => "İstanbul", "ANTALYA" => "Antalya". */
function city_label(string $s): string
{
    $words = preg_split('/\s+/u', trim($s)) ?: [];
    return implode(' ', array_map(static function (string $w): string {
        $first = strtr(mb_substr($w, 0, 1), ['i' => 'İ', 'ı' => 'I']);
        $rest = mb_strtolower(strtr(mb_substr($w, 1), ['İ' => 'i', 'I' => 'ı']));
        return mb_strtoupper($first) . $rest;
    }, $words));
}

function flash(string $type, string $key, array $params = []): void
{
    $_SESSION['flash'] = [...($_SESSION['flash'] ?? []), ['t' => $type, 'k' => $key, 'p' => $params]];
}

function take_flash(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return is_array($f) ? $f : [];
}

/** Yalnızca site içi yollara izin verir (açık yönlendirme koruması). */
function safe_path(mixed $r, string $fallback): string
{
    if (!is_string($r) || strlen($r) > 500 || !preg_match('#^/(?![/\\\\])[^\\\\\x00-\x20\x7f]*$#D', $r)) {
        return $fallback;
    }
    if (BASE_URL !== '' && !str_starts_with($r, BASE_URL . '/')) {
        return $fallback;
    }
    return $r;
}
