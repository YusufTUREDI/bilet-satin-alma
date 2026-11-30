<?php
declare(strict_types=1);
require __DIR__ . '/../inc/bootstrap.php';

is_post();
$u = current_user();
$start = match ($u['role'] ?? '') {
    'admin' => 'firmalar',
    'firm_admin' => $u['firm_id'] ? 'firma_sefer_listesi' : 'profil',
    default => '',
};
if ($start !== '') {
    redirect(url($start)); // yöneticiler bilet aramaz, kendi ekranlarıyla başlar
}
$trips = open_trips(db());
$routes = popular_routes($trips);
$values = ['shield' => 'value.fee', 'refund' => 'value.cancel', 'layers' => 'value.firms'];

page_start(t('home.title'), 'home');
?>
<section class="hero"><div class="container">
  <?= flashes_html() ?>
  <h1><?= e(t('home.headline')) ?></h1>
  <?= search_form_html(city_options($trips), '', '', date('Y-m-d')) ?>
</div></section>

<section class="values container">
  <?php foreach ($values as $ico => $key): ?>
    <div class="value"><?= icon($ico) ?><div><strong><?= e(t($key)) ?></strong><p><?= e(t($key . '_text')) ?></p></div></div>
  <?php endforeach; ?>
</section>

<section class="container section">
  <h2><?= e(t('home.routes')) ?></h2>
  <?php if (!$routes): ?>
    <div class="card empty"><?= icon('bus') ?><p><?= e(t('home.no_routes')) ?></p></div>
  <?php else: ?>
    <div class="route-grid">
      <?php foreach ($routes as $r): ?>
        <a class="route-card" href="<?= e(url('bilet_al', ['from_city' => $r['from'], 'to_city' => $r['to']])) ?>">
          <span class="route-art" aria-hidden="true"><i></i></span>
          <span class="route-body">
            <strong><?= e($r['from']) ?> → <?= e($r['to']) ?></strong>
            <small><?= e(t('home.trip_count', ['n' => $r['count']])) ?></small>
            <span class="route-price"><?= e(t('home.from_price')) ?> <b class="num"><?= e(money($r['price'])) ?></b></span>
          </span>
        </a>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>
<?php page_end();
