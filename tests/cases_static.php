<?php
declare(strict_types=1);

/** @var Env $env @var list<string> $pages */

$templates = [...(glob(ROOT . '/public/pages/*.php') ?: []), ROOT . '/public/index.php', ROOT . '/inc/layout.php', ROOT . '/inc/search_view.php'];
$allPhp = [...$templates, ...(glob(ROOT . '/inc/*.php') ?: [])];
$strip = static function (string $file): string { // yorumsuz kaynak
    $out = '';
    foreach (token_get_all((string)file_get_contents($file)) as $tok) {
        $out .= is_array($tok) ? (in_array($tok[0], [T_COMMENT, T_DOC_COMMENT], true) ? '' : $tok[1]) : $tok;
    }
    return $out;
};

section('Çeviri');
$tr = require ROOT . '/inc/lang/tr.php';
$en = require ROOT . '/inc/lang/en.php';
check('TR ve EN anahtarları aynı', array_diff_key($tr, $en) === [] && array_diff_key($en, $tr) === [],
    implode(',', array_keys(array_diff_key($tr, $en) + array_diff_key($en, $tr))));
check('boş çeviri yok', !in_array('', $tr, true) && !in_array('', $en, true));
$vars = static function (string $s): array { preg_match_all('/\{\w+\}/', $s, $m); sort($m[0]); return $m[0]; };
check('yer tutucular aynı', array_filter(array_keys($tr), static fn($k): bool => $vars($tr[$k]) !== $vars($en[$k] ?? '')) === []);
$trLetters = '/[ğüşıöçĞÜŞİÖÇ]/u';
$enBad = array_filter($en, static fn(string $v, string $k): bool => !in_array($k, ['brand', 'home.headline'], true) && preg_match('/[ğşıöçĞŞİÖÇ]/u', $v) === 1, ARRAY_FILTER_USE_BOTH);
check('EN metinlerinde Türkçe harf yok', $enBad === [], implode(',', array_keys($enBad)));
$keys = [];
foreach ($allPhp as $f) {
    preg_match_all("/\bt\('([a-z_]+\.[a-z_]+)'|'((?:err|ok)\.[a-z_]+)'|'(nav\.[a-z_]+)'|'(common\.[a-z_]+)'/", (string)file_get_contents($f), $m);
    $keys = [...$keys, ...array_filter([...$m[1], ...$m[2], ...$m[3], ...$m[4]])];
}
$missing = array_diff(array_unique($keys), array_keys($tr));
check('kullanılan her anahtar tanımlı', $missing === [], implode(',', $missing));
foreach ($templates as $f) {
    check('şablonda sabit Türkçe metin yok: ' . basename($f), !preg_match($trLetters, $strip($f)));
}
$sees = static function (Client $c, array $paths): void {
    foreach ($paths as $p) {
        $c->get($p . (str_contains($p, '?') ? '&' : '?') . 'lang=en');
        $text = html_entity_decode(strip_tags((string)preg_replace('#<(script|datalist|option|code|strong|td)\b.*?</\1>#s', '', $c->body)), ENT_QUOTES);
        $text = str_replace(['TÜREDİ', 'Türkiye', 'Gürsoylar'], '', $text);
        check("EN sayfa $p", $c->status === 200 && str_contains($c->body, '<html lang="en"') && !preg_match('/[ğşıĞŞİ]/u', $text),
            $c->status . ' ' . (preg_match('/.{0,20}[ğşıĞŞİ].{0,20}/u', $text, $m) ? $m[0] : ''));
        preg_match_all('/>\s*((?:err|ok|nav|common|search|seat|trip|ticket|tickets|firm|firms|users|role|auth|profile)\.[a-z_.]+)\s*</', $c->body, $m);
        check("ham anahtar yok $p", $m[1] === [], implode(',', $m[1]));
    }
};
$env->resetRates();
$sees(new Client(0), ['/', '/pages/login.php', '/pages/register.php', '/pages/bilet_al.php']);
$sees(as_user($env, 'usera'), ['/pages/biletlerim.php', '/pages/profil.php']);
$sees(as_user($env, 'firma'), ['/pages/firma_sefer_listesi.php', '/pages/firma_sefer_ekle.php', '/pages/kuponlar.php']);
$sees(as_user($env, 'root'), ['/pages/firmalar.php', '/pages/admin_firma_adminleri.php', '/pages/kullanici_listesi.php', '/pages/kuponlar.php']);
$x = new Client(0);
$x->get('/?lang=../../etc/passwd');
check('geçersiz dil Türkçeye düşer', $x->status === 200 && str_contains($x->body, '<html lang="tr"'));

section('A05 Şablon denetimi');
$safe = '/^(e|icon|csrf_field|flashes_html|errors_html|alert_html|pager_html|nav_html|search_form_html|fare_strip_html|filters_html|sort_tabs_html|trip_card_html|seat_panel_html|script_nonce_attr)\(/';
foreach ($templates as $f) {
    $src = (string)file_get_contents($f);
    preg_match_all('/<\?=\s*(.+?)\s*\?>/s', $src, $m);
    $bad = array_filter($m[1], static fn(string $x): bool => !preg_match($safe, $x)
        && !preg_match("/\?\s*'[^'\$]*'\s*:\s*'[^'\$]*'$/", $x) && !preg_match('/\?\s*(\w+_html)\(.*\)\s*:\s*\'\'$/s', $x)
        && !preg_match('/\?\s*\'\'\s*:\s*(\w+_html)\(.*\)$/s', $x) && $x !== '$nav');
    check('kaçışsız çıktı yok: ' . basename($f), $bad === [], implode(' | ', $bad));
    $withNonce = str_replace('<?= script_nonce_attr() ?>', 'nonce="x"', $src);
    $markup = basename($f) === 'bilet_pdf.php' ? '' : preg_replace('/<\?=.*?\?>/s', 'X', $withNonce);
    check('satır içi stil/olay yok: ' . basename($f), !preg_match('/<style|\sstyle=|\son[a-z]+=\s*["\']|<script(?![^>]*nonce)(?![^>]*script_nonce)|javascript:/i', $markup));
    check('CSRF alanı her POST formunda: ' . basename($f), preg_match_all('/<form[^>]*method="post"/', $src) <= substr_count($src, 'csrf_field()'));
}

section('A03/A05/A08 Kaynak denetimi');
foreach (array_unique($allPhp) as $f) {
    $src = $strip($f);
    check('tehlikeli işlev yok: ' . basename($f), !preg_match('/\b(eval|exec|shell_exec|system|passthru|popen|proc_open|unserialize|assert|create_function|extract)\s*\(/', preg_replace('/->exec\(/', '->q(', $src)));
    check('uzak istek yok: ' . basename($f), !preg_match('/curl_init|fsockopen|file_get_contents\(\s*[\'"]http|SoapClient/', $src));
    check('SQL içinde istek verisi yok: ' . basename($f), !preg_match('/(SELECT|UPDATE|INSERT|DELETE)[^;]*\$_(GET|POST|REQUEST|COOKIE)/s', $src));
}
$client = file_get_contents(ROOT . '/public/js/app.js') . file_get_contents(ROOT . '/public/css/styles.css');
check('istemcide dış kaynak, innerHTML, eval yok', !preg_match('#https?://|@import|innerHTML|outerHTML|document\.write|eval\(|insertAdjacentHTML#', $client));
check('yasak renk/efekt yok', !preg_match('/purple|violet|indigo|magenta|fuchsia/i', $client));
$all = '';
foreach (array_unique($allPhp) as $f) {
    $all .= (string)file_get_contents($f);
}
check('kodda gömülü anahtar/parola yok', !preg_match('/(api[_-]?key|secret|token)\s*=>?\s*[\'"][A-Za-z0-9_\-]{16,}|gh[pousr]_[A-Za-z0-9]{20,}|AKIA[0-9A-Z]{16}|BEGIN [A-Z ]*PRIVATE KEY/i', $all));
$composer = getenv('COMPOSER_PHAR');
if ($composer) {
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($composer) . ' audit --locked --no-interaction -d ' . escapeshellarg((string)realpath(ROOT)) . ' 2>&1', $out, $code);
    check('composer audit temiz', $code === 0, implode(' ', $out));
} else {
    echo "  ATLANDI composer audit (COMPOSER_PHAR tanımlı değil)\n";
}
