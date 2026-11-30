<?php
declare(strict_types=1);

const LANGS = ['tr', 'en'];

/** Dil: ?lang= > çerez > Türkçe. Yalnızca beyaz listedeki değerler kullanılır. */
function init_lang(): void
{
    $asked = $_GET['lang'] ?? null;
    $saved = $_COOKIE['bilet_lang'] ?? null;
    $lang = 'tr';
    if (is_string($asked) && in_array($asked, LANGS, true)) {
        $lang = $asked;
        setcookie('bilet_lang', $lang, [
            'expires' => time() + 31536000, 'path' => '/', 'secure' => is_https(),
            'httponly' => true, 'samesite' => 'Lax',
        ]);
    } elseif (is_string($saved) && in_array($saved, LANGS, true)) {
        $lang = $saved;
    }
    $GLOBALS['APP_LANG'] = $lang;
}

function lang(): string
{
    return $GLOBALS['APP_LANG'] ?? 'tr';
}

/** Çeviri metni. Çıktı HTML için güvenli değildir; her zaman e() ile basılır. */
function t(string $key, array $params = []): string
{
    static $dict = [];
    $lang = lang();
    $dict[$lang] ??= require __DIR__ . '/lang/' . ($lang === 'en' ? 'en' : 'tr') . '.php';
    $text = $dict[$lang][$key] ?? $key;
    $pairs = [];
    foreach ($params as $name => $value) {
        $pairs['{' . $name . '}'] = (string)$value;
    }
    return strtr($text, $pairs);
}

function money(int $cents): string
{
    return lang() === 'en'
        ? '₺' . number_format($cents / 100, 2, '.', ',')
        : '₺' . number_format($cents / 100, 2, ',', '.');
}

function to_datetime(?string $s): ?DateTimeImmutable
{
    if ($s === null || $s === '') {
        return null;
    }
    $d = date_create_immutable($s);
    return $d ?: null;
}

function month_name(int $m): string
{
    return explode(',', t('cal.months'))[$m - 1] ?? '';
}

function day_name(DateTimeImmutable $d): string
{
    return explode(',', t('cal.days'))[(int)$d->format('w')] ?? '';
}

function fmt_date(?string $s): string
{
    $d = to_datetime($s);
    return $d ? (int)$d->format('j') . ' ' . month_name((int)$d->format('n')) . ' ' . $d->format('Y') : '—';
}

function fmt_time(?string $s): string
{
    $d = to_datetime($s);
    return $d ? $d->format('H:i') : '—';
}

function fmt_datetime(?string $s): string
{
    return to_datetime($s) ? fmt_date($s) . ' ' . fmt_time($s) : '—';
}

/** Dakikayı "4 sa 30 dk" / "4h 30m" olarak yazar. */
function fmt_duration(int $minutes): string
{
    return t('fmt.duration', ['h' => intdiv($minutes, 60), 'm' => $minutes % 60]);
}

function status_label(string $type, string $status): string
{
    return t($type . '.status.' . $status);
}
