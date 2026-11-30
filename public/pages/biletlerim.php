<?php
declare(strict_types=1);
require __DIR__ . '/../../inc/bootstrap.php';

is_post();
$u = require_login();
$st = db()->prepare('SELECT k.id, k.seat_no, k.price_cents, k.status, k.purchased_at,
                            t.from_city, t.to_city, t.depart_at, t.arrive_at, f.name AS firm_name
                     FROM tickets k JOIN trips t ON t.id=k.trip_id JOIN firms f ON f.id=t.firm_id
                     WHERE k.user_id=? ORDER BY k.id DESC');
$st->execute([$u['id']]);
$rows = $st->fetchAll();

page_start(t('tickets.title'));
?>
<div class="container section">
  <h1><?= e(t('tickets.title')) ?></h1>
  <?= flashes_html() ?>
  <?php if (!$rows): ?>
    <div class="card empty"><?= icon('ticket') ?><h2><?= e(t('tickets.empty')) ?></h2><p><a class="btn" href="<?= e(url('bilet_al')) ?>"><?= e(t('nav.search')) ?></a></p></div>
  <?php endif; ?>
  <?php foreach ($rows as $r): ?>
    <article class="trip ticket is-<?= e($r['status']) ?>">
      <div class="trip-main">
        <div class="trip-firm"><span class="firm-logo" aria-hidden="true"><?= e(firm_initials($r['firm_name'])) ?></span>
          <div><strong><?= e($r['firm_name']) ?></strong>
            <div class="badges"><span class="badge badge-<?= $r['status'] === 'purchased' ? 'good' : 'off' ?>"><?= e(status_label('ticket', $r['status'])) ?></span></div></div></div>
        <div class="trip-line">
          <div class="stop"><b class="num"><?= e(fmt_time($r['depart_at'])) ?></b><span><?= e(city_label($r['from_city'])) ?></span><small><?= e(fmt_date($r['depart_at'])) ?></small></div>
          <div class="route"><small><?= e(t('tickets.seat', ['n' => abs((int)$r['seat_no'])])) ?></small><i></i></div>
          <div class="stop end"><b class="num"><?= e($r['arrive_at'] ? fmt_time($r['arrive_at']) : '—') ?></b><span><?= e(city_label($r['to_city'])) ?></span><small><?= e($r['arrive_at'] ? fmt_date($r['arrive_at']) : '') ?></small></div>
        </div>
        <div class="trip-buy">
          <span class="price num"><?= e(money((int)$r['price_cents'])) ?></span>
          <a class="btn outline" href="<?= e(url('bilet_pdf', ['id' => $r['id']])) ?>"><?= e(t('tickets.pdf')) ?></a>
          <?php if (cancellable($r['status'], $r['depart_at'])): ?>
            <form method="post" action="<?= e(url('bilet_iptal')) ?>" data-confirm="<?= e(t('tickets.confirm')) ?>">
              <?= csrf_field() ?><input type="hidden" name="ticket_id" value="<?= e($r['id']) ?>">
              <button class="btn danger" type="submit"><?= e(t('tickets.cancel')) ?></button>
            </form>
          <?php endif; ?>
        </div>
      </div>
    </article>
  <?php endforeach; ?>
</div>
<?php page_end();
