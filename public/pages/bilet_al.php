<?php
declare(strict_types=1);
require __DIR__ . '/../../inc/bootstrap.php';

$u = current_user();
$pdo = db();

if (is_post()) {
    $u = require_role('user');
    $back = safe_path($_POST['back'] ?? null, url('bilet_al'));
    try {
        $ticketId = purchase_ticket($pdo, $u['id'], input_int($_POST, 'trip_id'), input_int($_POST, 'seat_no'),
            strtoupper(input_str($_POST, 'coupon', 32)), input_int($_POST, 'price', -1));
        sec_log('ticket_purchased', ['uid' => $u['id'], 'ticket' => $ticketId]);
        flash('success', 'ok.purchased');
        redirect(url('biletlerim'));
    } catch (DomainError $ex) {
        sec_log('purchase_rejected', ['uid' => $u['id'], 'reason' => $ex->key]);
        flash('error', $ex->key, $ex->params);
        redirect($back);
    }
}
if ($u && $u['role'] !== 'user') {
    flash('error', 'err.users_only');
    redirect(url(''));
}

$from = input_str($_GET, 'from_city', 80);
$to = input_str($_GET, 'to_city', 80);
$day = parse_date(input_str($_GET, 'date', 10));
$sort = input_str($_GET, 'sort', 10);
$sort = in_array($sort, SORTS, true) ? $sort : 'best';
$openId = input_int($_GET, 'open');

$upcoming = open_trips($pdo);
$onRoute = array_values(array_filter($upcoming, static fn(array $t): bool
    => on_route($t, $from, $to) && (!$day || $t['day'] === $day->format('Y-m-d'))));
$firms = array_column($onRoute, 'firm_name', 'firm_id');
$selFirms = input_list($_GET, 'firm', array_map('strval', array_keys($firms)));
$selSlots = input_list($_GET, 'slot', array_keys(TIME_SLOTS));

$matched = filter_trips($onRoute, $selFirms, $selSlots);
$results = array_slice(sort_trips($matched, $sort), 0, RESULT_LIMIT);
$taken = taken_seats($pdo, array_column($results, 'id'));
$q = array_filter(['from_city' => $from, 'to_city' => $to, 'date' => $day?->format('Y-m-d'), 'sort' => $sort,
    'firm' => $selFirms, 'slot' => $selSlots], static fn($v): bool => $v !== '' && $v !== null && $v !== []);

$available = array_values(array_filter($matched, static fn(array $t): bool => $t['free'] > 0));
$cheapest = sort_trips($available, 'cheap')[0]['id'] ?? 0;
$best = sort_trips($available, 'best')[0]['id'] ?? 0;

page_start(t('search.title'), 'results');
?>
<section class="hero hero-slim"><div class="container"><?= search_form_html(city_options($upcoming), $from, $to, $day?->format('Y-m-d') ?? '') ?></div></section>
<div class="container">
  <?= flashes_html() ?>
  <?= $day ? fare_strip_html(fare_strip($pdo, $day, $from, $to), $q) : '' ?>
  <div class="results-grid">
    <?= filters_html($q, $firms, $selFirms, $selSlots) ?>
    <section>
      <div class="results-head">
        <h1><?= e($from !== '' && $to !== '' ? city_label($from) . ' → ' . city_label($to) : t('search.title')) ?></h1>
        <span class="muted"><?= e(t('search.count', ['n' => count($matched)])) ?></span>
        <button class="btn outline sheet-open" type="button" data-sheet-open><?= icon('filter') ?><span><?= e(t('filter.title')) ?></span></button>
      </div>
      <?= sort_tabs_html($q, $matched, $sort) ?>
      <?php if (!$results): ?>
        <div class="card empty"><?= icon('bus') ?><h2><?= e(t('search.empty')) ?></h2><p><?= e(t('search.empty_text')) ?></p></div>
      <?php endif; ?>
      <?php foreach ($results as $trip):
          $badges = [...($trip['id'] === $best ? ['best'] : []), ...($trip['id'] === $cheapest ? ['cheap'] : [])];
          echo trip_card_html($trip, $taken[$trip['id']] ?? [], $badges, $trip['id'] === $openId, $q, $u);
      endforeach; ?>
    </section>
  </div>
</div>
<?php page_end();
