<?php
declare(strict_types=1);

/** Geçerli sayfanın başka dildeki adresi. */
function lang_href(string $lang): string
{
    $query = array_filter($_GET, 'is_scalar');
    foreach (['firm', 'slot'] as $list) {
        if (is_array($_GET[$list] ?? null)) {
            $query[$list] = array_filter($_GET[$list], 'is_scalar');
        }
    }
    return (string)($_SERVER['SCRIPT_NAME'] ?? '/') . '?' . http_build_query([...$query, 'lang' => $lang]);
}

/** @return array<string,string> sayfa => çeviri anahtarı */
function nav_links(?array $u): array
{
    return match ($u['role'] ?? '') {
        'admin' => ['firmalar' => 'nav.firms', 'admin_firma_adminleri' => 'nav.firm_admins',
                    'kullanici_listesi' => 'nav.users', 'kuponlar' => 'nav.coupons'],
        'firm_admin' => ['firma_sefer_listesi' => 'nav.my_trips', 'firma_sefer_ekle' => 'nav.add_trip',
                         'kuponlar' => 'nav.coupons'],
        'user' => ['bilet_al' => 'nav.search', 'biletlerim' => 'nav.my_tickets'],
        default => ['bilet_al' => 'nav.search'],
    };
}

function nav_html(): string
{
    $u = current_user();
    $here = basename((string)($_SERVER['SCRIPT_NAME'] ?? ''), '.php');
    ob_start(); ?>
<header class="site-header">
  <div class="container header-row">
    <a class="brand" href="<?= e(url('')) ?>"><?= icon('bus') ?><span><?= e(t('brand')) ?></span></a>
    <nav class="nav-links" aria-label="<?= e(t('nav.main')) ?>">
      <?php foreach (nav_links($u) as $page => $key): ?>
        <a href="<?= e(url($page)) ?>"<?= $page === $here ? ' aria-current="page"' : '' ?>><?= e(t($key)) ?></a>
      <?php endforeach; ?>
    </nav>
    <div class="nav-side">
      <span class="lang-switch">
        <?php foreach (LANGS as $code): ?>
          <a href="<?= e(lang_href($code)) ?>" hreflang="<?= e($code) ?>"<?= $code === lang() ? ' aria-current="true"' : '' ?>><?= e(strtoupper($code)) ?></a>
        <?php endforeach; ?>
      </span>
      <?php if ($u): ?>
        <?php if ($u['role'] === 'user'): ?>
          <span class="wallet" title="<?= e(t('nav.wallet')) ?>"><?= icon('wallet') ?><span class="num"><?= e(money($u['credit_cents'])) ?></span></span>
        <?php endif; ?>
        <a class="nav-profile" href="<?= e(url('profil')) ?>" aria-label="<?= e(t('nav.profile')) ?>"><?= icon('user') ?><span><?= e(t('nav.profile')) ?></span></a>
        <form method="post" action="<?= e(url('cikis')) ?>"><?= csrf_field() ?><button class="pill" type="submit"><?= e(t('nav.logout')) ?></button></form>
      <?php else: ?>
        <a class="nav-profile" href="<?= e(url('register')) ?>"><?= e(t('nav.register')) ?></a>
        <a class="pill" href="<?= e(url('login')) ?>"><?= e(t('nav.login')) ?></a>
      <?php endif; ?>
    </div>
  </div>
</header>
<?php
    return (string)ob_get_clean();
}

function page_start(string $title, string $bodyClass = ''): void
{
    $nav = nav_html(); ?>
<!doctype html>
<html lang="<?= e(lang()) ?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title><?= e($title . ' · ' . t('brand')) ?></title>
  <link rel="icon" href="data:,">
  <link rel="stylesheet" href="<?= e(BASE_URL) ?>/css/styles.css">
</head>
<body class="<?= e($bodyClass) ?>">
<a class="skip" href="#main"><?= e(t('nav.skip')) ?></a>
<?= $nav ?>
<main id="main">
<?php
}

function page_end(): void
{ ?>
</main>
<footer class="site-footer"><div class="container"><span>&copy; <?= e(date('Y')) ?> <?= e(t('brand')) ?></span><span><?= e(t('footer.note')) ?></span></div></footer>
<script src="<?= e(BASE_URL) ?>/js/app.js" <?= script_nonce_attr() ?>></script>
</body>
</html>
<?php
}

function alert_html(string $type, string $text): string
{
    $class = $type === 'success' ? 'alert-success' : ($type === 'info' ? 'alert-info' : 'alert-error');
    return '<div class="alert ' . $class . '" role="' . ($type === 'error' ? 'alert' : 'status') . '">' . e($text) . '</div>';
}

function flashes_html(): string
{
    return implode('', array_map(
        static fn(array $f): string => alert_html((string)$f['t'], t((string)$f['k'], (array)$f['p'])),
        take_flash()
    ));
}

/** @param list<string> $keys çeviri anahtarları */
function errors_html(array $keys): string
{
    if (!$keys) {
        return '';
    }
    $items = implode('', array_map(static fn(string $k): string => '<li>' . e(t($k)) . '</li>', $keys));
    return '<div class="alert alert-error" role="alert"><ul>' . $items . '</ul></div>';
}

function pager_html(string $page, array $query, int $current, int $total): string
{
    if ($total <= 1) {
        return '';
    }
    $html = '<nav class="pager" aria-label="' . e(t('pager.label')) . '">';
    for ($i = max(1, $current - 2); $i <= min($total, $current + 2); $i++) {
        $html .= $i === $current
            ? '<span class="pager-now" aria-current="page">' . e($i) . '</span>'
            : '<a href="' . e(url($page, [...$query, 'p' => $i])) . '">' . e($i) . '</a>';
    }
    return $html . '</nav>';
}

function render_error(int $status, string $key): never
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    ob_start();
    http_response_code($status);
    page_start(t('err.title'));
    echo '<div class="container narrow"><section class="card center"><p class="error-code num">' . e($status) . '</p><h1>'
        . e(t($key)) . '</h1><p><a class="btn" href="' . e(url('')) . '">' . e(t('nav.home')) . '</a></p></section></div>';
    page_end();
    exit;
}

/** Veritabanı dahil hiçbir şeye bağlı olmayan son çare hata sayfası. */
function render_plain_error(): void
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code(500);
    $isEn = lang() === 'en';
    echo '<!doctype html><html lang="' . ($isEn ? 'en' : 'tr') . '"><meta charset="utf-8"><title>500</title><h1>'
        . e(t('err.server')) . '</h1></html>';
}
