<?php
declare(strict_types=1);
require __DIR__ . '/../../inc/bootstrap.php';

$u = require_firm(true);
$errors = [];

if (is_post()) {
    [$errors, $fields] = validate_trip($_POST);
    if (!$errors) {
        $id = create_trip(db(), (int)$u['firm_id'], $fields);
        sec_log('trip_created', ['uid' => $u['id'], 'trip' => $id]);
        flash('success', 'ok.trip_created');
        redirect(url('firma_sefer_listesi'));
    }
}
$posted = $errors !== [];
$seatDefault = $posted ? input_str($_POST, 'seat_count', 3) : (string)MAX_SEATS;

page_start(t('tripform.add_title'));
?>
<div class="container narrow">
  <section class="card">
    <h1><?= e(t('tripform.add_title')) ?></h1>
    <?= errors_html($errors) ?>
    <form method="post" class="stack">
      <?= csrf_field() ?>
      <label><?= e(t('tripform.from')) ?><input name="from_city" required maxlength="80" value="<?= e(input_str($_POST, 'from_city', 80)) ?>"></label>
      <label><?= e(t('tripform.to')) ?><input name="to_city" required maxlength="80" value="<?= e(input_str($_POST, 'to_city', 80)) ?>"></label>
      <label><?= e(t('tripform.depart')) ?><input type="datetime-local" name="depart_at" required value="<?= e(input_str($_POST, 'depart_at', 16)) ?>"></label>
      <label><?= e(t('tripform.arrive')) ?><input type="datetime-local" name="arrive_at" value="<?= e(input_str($_POST, 'arrive_at', 16)) ?>"><span class="hint"><?= e(t('tripform.optional')) ?></span></label>
      <label><?= e(t('tripform.price')) ?><input name="price" required inputmode="decimal" maxlength="20" value="<?= e(input_str($_POST, 'price', 20)) ?>"></label>
      <label><?= e(t('tripform.seats')) ?><input type="number" name="seat_count" required min="1" max="<?= e(MAX_SEATS) ?>" value="<?= e($seatDefault) ?>"></label>
      <div class="form-actions">
        <button class="btn" type="submit"><?= e(t('common.save')) ?></button>
        <a href="<?= e(url('firma_sefer_listesi')) ?>"><?= e(t('common.back')) ?></a>
      </div>
    </form>
  </section>
</div>
<?php page_end();
