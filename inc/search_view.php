<?php
declare(strict_types=1);

/** Birleşik arama çubuğu (ana sayfa ve sonuç ekranı). */
function search_form_html(array $cities, string $from, string $to, string $date): string
{
    $today = date('Y-m-d');
    ob_start(); ?>
<form class="searchbar" method="get" action="<?= e(url('bilet_al')) ?>" role="search">
  <label class="sb-field"><span><?= e(t('search.from')) ?></span>
    <input name="from_city" list="cities" maxlength="80" autocomplete="off" value="<?= e($from) ?>" placeholder="<?= e(t('search.from_ph')) ?>"></label>
  <button class="sb-swap" type="button" data-swap aria-label="<?= e(t('search.swap')) ?>"><?= icon('swap') ?></button>
  <label class="sb-field"><span><?= e(t('search.to')) ?></span>
    <input name="to_city" list="cities" maxlength="80" autocomplete="off" value="<?= e($to) ?>" placeholder="<?= e(t('search.to_ph')) ?>"></label>
  <div class="sb-field sb-date">
    <label for="sb-date"><?= e(t('search.date')) ?></label>
    <div class="sb-date-row">
      <input id="sb-date" type="date" name="date" min="<?= e($today) ?>" value="<?= e($date) ?>">
      <span class="sb-chips">
        <button type="button" data-date="<?= e($today) ?>"><?= e(t('search.today')) ?></button>
        <button type="button" data-date="<?= e(date('Y-m-d', strtotime('+1 day'))) ?>"><?= e(t('search.tomorrow')) ?></button>
      </span>
    </div>
  </div>
  <button class="sb-submit" type="submit"><?= icon('search') ?><span><?= e(t('search.submit')) ?></span></button>
  <datalist id="cities"><?php foreach ($cities as $c): ?><option value="<?= e($c) ?>"></option><?php endforeach; ?></datalist>
</form>
<?php
    return (string)ob_get_clean();
}

function fare_strip_html(array $days, array $query): string
{
    $prices = array_filter(array_column($days, 'price'), 'is_int');
    $low = $prices ? min($prices) : null;
    $html = '<nav class="fare-strip" aria-label="' . e(t('strip.label')) . '">';
    foreach ($days as $d) {
        $inner = '<span class="fs-day">' . e(day_name($d['date'])) . '</span><span class="fs-date">'
            . e($d['date']->format('j') . ' ' . month_name((int)$d['date']->format('n'))) . '</span><span class="fs-price num">'
            . e($d['price'] === null ? '—' : money($d['price'])) . '</span>';
        $class = 'fs-item' . ($d['selected'] ? ' is-selected' : '') . ($d['price'] !== null && $d['price'] === $low ? ' is-low' : '');
        $html .= $d['past']
            ? '<span class="' . $class . ' is-past">' . $inner . '</span>'
            : '<a class="' . $class . '" href="' . e(url('bilet_al', [...$query, 'date' => $d['date']->format('Y-m-d')])) . '"'
                . ($d['selected'] ? ' aria-current="date"' : '') . '>' . $inner . '</a>';
    }
    return $html . '</nav>';
}

/** @param array<string,mixed> $q geçerli arama sorgusu */
function filters_html(array $q, array $firms, array $selFirms, array $selSlots): string
{
    ob_start(); ?>
<aside class="filters" id="filters" aria-label="<?= e(t('filter.title')) ?>">
  <form method="get" action="<?= e(url('bilet_al')) ?>" data-autosubmit>
    <div class="filters-head"><h2><?= e(t('filter.title')) ?></h2>
      <button class="icon-btn" type="button" data-sheet-close aria-label="<?= e(t('filter.close')) ?>"><?= icon('close') ?></button></div>
    <?php foreach (['from_city', 'to_city', 'date', 'sort'] as $k): ?>
      <input type="hidden" name="<?= e($k) ?>" value="<?= e((string)($q[$k] ?? '')) ?>">
    <?php endforeach; ?>
    <details open><summary><?= e(t('filter.time')) ?></summary>
      <?php foreach (TIME_SLOTS as $slot => $range): ?>
        <label class="check"><input type="checkbox" name="slot[]" value="<?= e($slot) ?>"<?= in_array($slot, $selSlots, true) ? ' checked' : '' ?>>
          <span><?= e(t('slot.' . $slot)) ?></span><small class="num"><?= e(sprintf('%02d–%02d', $range[0], $range[1])) ?></small></label>
      <?php endforeach; ?>
    </details>
    <?php if ($firms): ?>
    <details open><summary><?= e(t('filter.firm')) ?></summary>
      <?php foreach ($firms as $id => $name): ?>
        <label class="check"><input type="checkbox" name="firm[]" value="<?= e($id) ?>"<?= in_array((string)$id, $selFirms, true) ? ' checked' : '' ?>>
          <span><?= e($name) ?></span></label>
      <?php endforeach; ?>
    </details>
    <?php endif; ?>
    <button class="btn block" type="submit"><?= e(t('filter.apply')) ?></button>
  </form>
</aside>
<?php
    return (string)ob_get_clean();
}

function sort_tabs_html(array $q, array $trips, string $sort): string
{
    $html = '<nav class="sort-tabs" aria-label="' . e(t('sort.label')) . '">';
    foreach (SORTS as $s) {
        $top = sort_trips($trips, $s)[0] ?? null;
        $hint = $top ? ($s === 'early' ? fmt_time($top['depart_at']) : money($top['price_cents'])) : '—';
        $html .= '<a href="' . e(url('bilet_al', [...$q, 'sort' => $s])) . '"' . ($s === $sort ? ' aria-current="true"' : '') . '><span>'
            . e(t('sort.' . $s)) . '</span><small class="num">' . e($hint) . '</small></a>';
    }
    return $html . '</nav>';
}

function firm_initials(string $name): string
{
    $words = preg_split('/\s+/u', trim($name)) ?: [];
    $letters = array_map(static fn(string $w): string => mb_substr($w, 0, 1), array_slice($words, 0, 2));
    return mb_strtoupper(implode('', $letters));
}

/** @param list<string> $badges */
function trip_card_html(array $trip, array $taken, array $badges, bool $open, array $q, ?array $u): string
{
    $id = $trip['id'];
    ob_start(); ?>
<article class="trip" id="trip-<?= e($id) ?>">
  <div class="trip-main">
    <div class="trip-firm">
      <span class="firm-logo" aria-hidden="true"><?= e(firm_initials($trip['firm_name'])) ?></span>
      <div><strong><?= e($trip['firm_name']) ?></strong>
        <div class="badges">
          <?php foreach ($badges as $b): ?><span class="badge badge-good"><?= e(t('badge.' . $b)) ?></span><?php endforeach; ?>
          <?php if ($trip['free'] > 0 && $trip['free'] <= LOW_SEAT_THRESHOLD): ?><span class="badge badge-warn"><?= e(t('badge.last', ['n' => $trip['free']])) ?></span><?php endif; ?>
        </div>
      </div>
    </div>
    <div class="trip-line">
      <div class="stop"><b class="num"><?= e(fmt_time($trip['depart_at'])) ?></b><span><?= e(city_label($trip['from_city'])) ?></span><small><?= e(fmt_date($trip['depart_at'])) ?></small></div>
      <div class="route"><small><?= e($trip['minutes'] ? fmt_duration($trip['minutes']) : t('trip.no_duration')) ?></small><i></i></div>
      <div class="stop end"><b class="num"><?= e($trip['arrive_at'] ? fmt_time($trip['arrive_at']) : '—') ?></b><span><?= e(city_label($trip['to_city'])) ?></span><small><?= e($trip['arrive_at'] ? fmt_date($trip['arrive_at']) : '') ?></small></div>
    </div>
    <div class="trip-buy">
      <span class="price num"><?= e(money($trip['price_cents'])) ?></span>
      <small><?= e(t('trip.free', ['n' => $trip['free']])) ?></small>
      <?php if ($trip['free'] < 1): ?>
        <span class="btn is-disabled"><?= e(t('trip.full')) ?></span>
      <?php else: ?>
        <a class="btn" data-panel="panel-<?= e($id) ?>" aria-expanded="<?= $open ? 'true' : 'false' ?>" aria-controls="panel-<?= e($id) ?>" href="<?= e(url('bilet_al', [...$q, 'open' => $id]) . '#trip-' . $id) ?>"><?= e(t('trip.pick')) ?></a>
      <?php endif; ?>
    </div>
  </div>
  <?php if ($trip['free'] > 0): ?>
    <div class="seat-panel" id="panel-<?= e($id) ?>"<?= $open ? '' : ' hidden' ?>><?= seat_panel_html($trip, $taken, $q, $u) ?></div>
  <?php endif; ?>
</article>
<?php
    return (string)ob_get_clean();
}

function seat_panel_html(array $trip, array $taken, array $q, ?array $u): string
{
    ob_start(); ?>
<form method="post" action="<?= e(url('bilet_al')) ?>" class="seat-form" data-price="<?= e($trip['price_cents']) ?>">
  <?= csrf_field() ?>
  <input type="hidden" name="trip_id" value="<?= e($trip['id']) ?>">
  <input type="hidden" name="price" value="<?= e($trip['price_cents']) ?>">
  <input type="hidden" name="back" value="<?= e(url('bilet_al', [...$q, 'open' => $trip['id']])) ?>">
  <div class="cabin-wrap">
    <div class="cabin" role="radiogroup" aria-label="<?= e(t('seat.group')) ?>">
      <div class="cabin-front"><?= icon('wheel') ?><small><?= e(t('seat.driver')) ?></small></div>
      <div class="cabin-seats">
        <?php for ($n = 1; $n <= $trip['seat_count']; $n++): $isTaken = in_array($n, $taken, true); ?>
          <label class="seat row-<?= e(($n - 1) % 3 + 1) ?><?= $isTaken ? ' is-taken' : '' ?>"><input type="radio" name="seat_no" value="<?= e($n) ?>" required<?= $isTaken ? ' disabled' : '' ?>><span class="num"><?= e($n) ?></span></label>
        <?php endfor; ?>
      </div>
    </div>
    <ul class="legend"><li><i class="lg-free"></i><?= e(t('seat.free')) ?></li><li><i class="lg-taken"></i><?= e(t('seat.taken')) ?></li><li><i class="lg-selected"></i><?= e(t('seat.selected')) ?></li></ul>
  </div>
  <div class="summary">
    <div class="sum-row"><span><?= e(t('seat.your')) ?></span><b class="num" data-seat>—</b></div>
    <div class="sum-row"><span><?= e(t('seat.total')) ?></span><b class="price num"><?= e(money($trip['price_cents'])) ?></b></div>
    <?php if ($u): ?>
      <label><?= e(t('seat.coupon')) ?><input name="coupon" maxlength="32" autocomplete="off" placeholder="<?= e(t('seat.coupon_ph')) ?>"></label>
      <button class="btn block" type="submit"><?= e(t('seat.pay')) ?></button>
      <small class="muted"><?= e(t('seat.wallet', ['amount' => money($u['credit_cents'])])) ?></small>
    <?php else: ?>
      <a class="btn block" href="<?= e(url('login', ['r' => url('bilet_al', [...$q, 'open' => $trip['id']])])) ?>"><?= e(t('seat.login')) ?></a>
    <?php endif; ?>
  </div>
</form>
<?php
    return (string)ob_get_clean();
}
