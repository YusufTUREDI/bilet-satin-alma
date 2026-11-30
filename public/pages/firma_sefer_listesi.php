<?php
declare(strict_types=1);
require __DIR__ . '/../../inc/bootstrap.php';

$u = require_firm();
is_post();
$pdo = db();
$firmId = (int)$u['firm_id'];
$now = date('Y-m-d H:i');
const TRIP_STATUS_FILTERS = ['active', 'cancelled', 'past'];

$fromCity = input_str($_GET, 'from_city', 80);
$toCity = input_str($_GET, 'to_city', 80);
$dateMin = parse_date(input_str($_GET, 'date_min', 10));
$dateMax = parse_date(input_str($_GET, 'date_max', 10));
$status = input_str($_GET, 'status', 10);
$status = in_array($status, TRIP_STATUS_FILTERS, true) ? $status : '';

$like = static fn(string $s): string => '%' . strtr($s, ['\\' => '\\\\', '%' => '\\%', '_' => '\\_']) . '%';
$where = ['t.firm_id=?'];
$params = [$firmId];
if ($fromCity !== '') {
    $where[] = "t.from_city LIKE ? ESCAPE '\\'";
    $params[] = $like($fromCity);
}
if ($toCity !== '') {
    $where[] = "t.to_city LIKE ? ESCAPE '\\'";
    $params[] = $like($toCity);
}
if ($dateMin) {
    $where[] = 't.depart_at >= ?';
    $params[] = $dateMin->format('Y-m-d');
}
if ($dateMax) {
    $where[] = 't.depart_at < ?';
    $params[] = $dateMax->modify('+1 day')->format('Y-m-d');
}
if ($status === 'active') {
    $where[] = "t.status='active' AND t.depart_at > ?";
    $params[] = $now;
} elseif ($status === 'cancelled') {
    $where[] = "t.status='cancelled'";
} elseif ($status === 'past') {
    $where[] = "(t.status='past' OR (t.status='active' AND t.depart_at <= ?))";
    $params[] = $now;
}
$whereSql = implode(' AND ', $where);

$per = 10;
$page = max(1, input_int($_GET, 'p', 1));
$st = $pdo->prepare("SELECT COUNT(*) FROM trips t WHERE $whereSql");
$st->execute($params);
$pages = max(1, (int)ceil((int)$st->fetchColumn() / $per));
$page = min($page, $pages);
$st = $pdo->prepare("SELECT t.id, t.from_city, t.to_city, t.depart_at, t.arrive_at, t.price_cents, t.seat_count, t.status,
        (SELECT COUNT(*) FROM tickets k WHERE k.trip_id=t.id AND k.status='purchased') AS sold
    FROM trips t WHERE $whereSql ORDER BY t.depart_at DESC, t.id DESC LIMIT " . $per . ' OFFSET ' . (($page - 1) * $per));
$st->execute($params);
$rows = $st->fetchAll();

$query = array_filter([
    'from_city' => $fromCity, 'to_city' => $toCity, 'status' => $status,
    'date_min' => $dateMin?->format('Y-m-d') ?? '', 'date_max' => $dateMax?->format('Y-m-d') ?? '',
], static fn(string $v): bool => $v !== '');

page_start(t('mytrips.title'));
?>
<div class="container section">
  <h1><?= e(t('mytrips.title')) ?></h1>
  <?= flashes_html() ?>
  <?= $u['firm_active'] ? '' : alert_html('error', t('err.firm_inactive')) ?>

  <section class="card">
    <form method="get" class="toolbar" role="search">
      <label><?= e(t('tripform.from')) ?><input name="from_city" maxlength="80" value="<?= e($fromCity) ?>"></label>
      <label><?= e(t('tripform.to')) ?><input name="to_city" maxlength="80" value="<?= e($toCity) ?>"></label>
      <label><?= e(t('mytrips.date_min')) ?><input type="date" name="date_min" value="<?= e($dateMin?->format('Y-m-d')) ?>"></label>
      <label><?= e(t('mytrips.date_max')) ?><input type="date" name="date_max" value="<?= e($dateMax?->format('Y-m-d')) ?>"></label>
      <label><?= e(t('common.status')) ?>
        <select name="status"><option value=""><?= e(t('mytrips.all')) ?></option>
          <?php foreach (TRIP_STATUS_FILTERS as $s): ?><option value="<?= e($s) ?>"<?= $s === $status ? ' selected' : '' ?>><?= e(status_label('trip', $s)) ?></option><?php endforeach; ?></select></label>
      <div class="form-actions">
        <button class="btn" type="submit"><?= e(t('filter.apply')) ?></button>
        <a href="<?= e(url('firma_sefer_listesi')) ?>"><?= e(t('mytrips.reset')) ?></a>
      </div>
    </form>
  </section>

  <div class="table-wrap"><table>
    <thead><tr><th><?= e(t('mytrips.route')) ?></th><th><?= e(t('tripform.depart')) ?></th><th><?= e(t('tripform.price')) ?></th><th><?= e(t('mytrips.sold')) ?></th><th><?= e(t('common.status')) ?></th><th><?= e(t('common.actions')) ?></th></tr></thead>
    <tbody>
    <?php if (!$rows): ?><tr><td colspan="6"><?= e(t('common.empty')) ?></td></tr><?php endif; ?>
    <?php foreach ($rows as $r):
        $open = trip_is_open($r);
        $shown = ($r['status'] === 'active' && !$open) ? 'past' : $r['status']; ?>
      <tr>
        <td><?= e(city_label($r['from_city'])) ?> → <?= e(city_label($r['to_city'])) ?></td>
        <td class="num"><?= e(fmt_datetime($r['depart_at'])) ?></td>
        <td class="num"><?= e(money((int)$r['price_cents'])) ?></td>
        <td class="num"><?= e($r['sold']) ?> / <?= e($r['seat_count']) ?></td>
        <td><span class="badge badge-<?= $shown === 'active' ? 'good' : 'off' ?>"><?= e(status_label('trip', $shown)) ?></span></td>
        <td><div class="row-actions">
          <?php if ($open): ?>
            <a class="btn outline small" href="<?= e(url('sefer_duzenle', ['id' => $r['id']])) ?>"><?= e(t('mytrips.edit')) ?></a>
            <form method="post" action="<?= e(url('sefer_iptal')) ?>" data-confirm="<?= e(t('mytrips.cancel_confirm')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= e($r['id']) ?>"><button class="btn danger small" type="submit"><?= e(t('mytrips.cancel')) ?></button></form>
          <?php endif; ?>
        </div></td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?= pager_html('firma_sefer_listesi', $query, $page, $pages) ?>
</div>
<?php page_end();
