<?php
declare(strict_types=1);
require __DIR__ . '/../../inc/bootstrap.php';

$u = require_firm();
$isPost = is_post();
if ($isPost) {
    $u = require_firm(true);
}
$id = input_int($_POST, 'id') ?: input_int($_GET, 'id');
$trip = firm_trip(db(), (int)$u['firm_id'], $id) ?? render_error(404, 'err.not_found');
if (!trip_is_open($trip)) {
    render_error(403, 'err.trip_closed');
}

$errors = [];
if ($isPost) {
    [$errors, $fields] = validate_trip($_POST);
    if (!$errors) {
        try {
            update_trip(db(), (int)$u['firm_id'], $id, $fields);
            sec_log('trip_updated', ['uid' => $u['id'], 'trip' => $id]);
            flash('success', 'ok.saved');
            redirect(url('firma_sefer_listesi'));
        } catch (DomainError $ex) {
            $errors = [$ex->key];
        }
    }
}

$sold = (int)$trip['sold'];
$posted = $errors !== [];
$val = static fn(string $key, int $max): string => $posted ? input_str($_POST, $key, $max) : '';
$dt = static fn(?string $s): string => $s === null ? '' : str_replace(' ', 'T', $s);
$price = number_format((int)$trip['price_cents'] / 100, 2, '.', '');

page_start(t('tripform.edit_title'));
?>
<div class="container narrow">
  <section class="card">
    <h1><?= e(t('tripform.edit_title')) ?></h1>
    <?= $sold > 0 ? alert_html('info', t('tripform.sold_notice', ['n' => $sold])) : '' ?>
    <?= errors_html($errors) ?>
    <form method="post" class="stack">
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= e($id) ?>">
      <label><?= e(t('tripform.from')) ?><input name="from_city" required maxlength="80"<?= $sold > 0 ? ' readonly' : '' ?> value="<?= e($posted ? $val('from_city', 80) : $trip['from_city']) ?>"></label>
      <label><?= e(t('tripform.to')) ?><input name="to_city" required maxlength="80"<?= $sold > 0 ? ' readonly' : '' ?> value="<?= e($posted ? $val('to_city', 80) : $trip['to_city']) ?>"></label>
      <label><?= e(t('tripform.depart')) ?><input type="datetime-local" name="depart_at" required<?= $sold > 0 ? ' readonly' : '' ?> value="<?= e($posted ? $val('depart_at', 16) : $dt($trip['depart_at'])) ?>"></label>
      <label><?= e(t('tripform.arrive')) ?><input type="datetime-local" name="arrive_at"<?= $sold > 0 ? ' readonly' : '' ?> value="<?= e($posted ? $val('arrive_at', 16) : $dt($trip['arrive_at'])) ?>"><span class="hint"><?= e(t('tripform.optional')) ?></span></label>
      <label><?= e(t('tripform.price')) ?><input name="price" required inputmode="decimal" maxlength="20" value="<?= e($posted ? $val('price', 20) : $price) ?>"></label>
      <label><?= e(t('tripform.seats')) ?><input type="number" name="seat_count" required min="1" max="<?= e(MAX_SEATS) ?>" value="<?= e($posted ? $val('seat_count', 3) : $trip['seat_count']) ?>"></label>
      <div class="form-actions">
        <button class="btn" type="submit"><?= e(t('common.save')) ?></button>
        <a href="<?= e(url('firma_sefer_listesi')) ?>"><?= e(t('common.back')) ?></a>
      </div>
    </form>
  </section>
</div>
<?php page_end();
