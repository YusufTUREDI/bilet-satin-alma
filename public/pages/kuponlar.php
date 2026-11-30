<?php
declare(strict_types=1);
require __DIR__ . '/../../inc/bootstrap.php';

$u = require_role('admin', 'firm_admin');
$isAdmin = $u['role'] === 'admin';
if (!$isAdmin) {
    $u = require_firm();
}
$pdo = db();
$errors = [];

if (is_post()) {
    if (!$isAdmin) {
        require_firm(true);
    }
    $action = input_str($_POST, 'islem', 10);
    try {
        if ($action === 'ekle') {
            [$errors, $fields] = validate_coupon($_POST);
            if (!$errors) {
                $scope = input_str($_POST, 'firm_id', 10);
                $firmId = $isAdmin ? ($scope === 'global' ? null : input_int($_POST, 'firm_id')) : (int)$u['firm_id'];
                create_coupon($pdo, $firmId, $fields);
                flash('success', 'ok.coupon_created');
            }
        } elseif ($action === 'durum') {
            set_coupon_active($pdo, $u, input_int($_POST, 'id'), input_str($_POST, 'to', 1) === '1' ? 1 : 0);
            flash('success', 'ok.saved');
        } elseif ($action === 'sil') {
            delete_coupon($pdo, $u, input_int($_POST, 'id'));
            flash('success', 'ok.coupon_deleted');
        } else {
            render_error(400, 'err.bad_request');
        }
        if (!$errors) {
            sec_log('coupon_' . $action, ['uid' => $u['id']]);
            redirect(url('kuponlar'));
        }
    } catch (DomainError $ex) {
        $errors = [$ex->key];
    }
}

$per = 12;
$page = max(1, input_int($_GET, 'p', 1));
$where = $isAdmin ? '1=1' : 'c.firm_id=?';
$params = $isAdmin ? [] : [(int)$u['firm_id']];
$st = $pdo->prepare("SELECT COUNT(*) FROM coupons c WHERE $where");
$st->execute($params);
$pages = max(1, (int)ceil((int)$st->fetchColumn() / $per));
$page = min($page, $pages);
$st = $pdo->prepare("SELECT c.*, f.name AS firm_name FROM coupons c LEFT JOIN firms f ON f.id=c.firm_id
                     WHERE $where ORDER BY c.id DESC LIMIT " . $per . ' OFFSET ' . (($page - 1) * $per));
$st->execute($params);
$rows = $st->fetchAll();
$firms = $isAdmin ? $pdo->query('SELECT id, name FROM firms WHERE is_active=1 ORDER BY name')->fetchAll() : [];

page_start(t('coupons.title'));
?>
<div class="container section">
  <h1><?= e(t('coupons.title')) ?></h1>
  <?= flashes_html() ?>
  <?= errors_html($errors) ?>

  <section class="card">
    <h2><?= e(t('coupons.add')) ?></h2>
    <form method="post" class="form-grid">
      <?= csrf_field() ?><input type="hidden" name="islem" value="ekle">
      <label><?= e(t('coupons.scope')) ?>
        <?php if ($isAdmin): ?>
          <select name="firm_id"><option value="global"><?= e(t('coupons.global')) ?></option>
            <?php foreach ($firms as $f): ?><option value="<?= e($f['id']) ?>"><?= e($f['name']) ?></option><?php endforeach; ?></select>
        <?php else: ?><input value="<?= e($u['firm_name']) ?>" disabled><?php endif; ?></label>
      <label><?= e(t('coupons.code')) ?><input name="code" required maxlength="32" pattern="[A-Za-z0-9_-]{3,32}" value="<?= e(input_str($_POST, 'code', 32)) ?>"></label>
      <label><?= e(t('coupons.percent')) ?><input type="number" name="discount_percent" min="1" max="100" value="<?= e(input_str($_POST, 'discount_percent', 3)) ?>"></label>
      <label><?= e(t('coupons.amount')) ?><input name="discount_amount" inputmode="decimal" maxlength="12" value="<?= e(input_str($_POST, 'discount_amount', 12)) ?>"></label>
      <label><?= e(t('coupons.max')) ?><input type="number" name="max_uses" min="1" value="<?= e(input_str($_POST, 'max_uses', 9)) ?>"></label>
      <label><?= e(t('coupons.from')) ?><input type="date" name="valid_from" value="<?= e(input_str($_POST, 'valid_from', 10)) ?>"></label>
      <label><?= e(t('coupons.until')) ?><input type="date" name="valid_until" value="<?= e(input_str($_POST, 'valid_until', 10)) ?>"></label>
      <label><?= e(t('common.status')) ?><select name="is_active"><option value="1"><?= e(t('common.active')) ?></option><option value="0"><?= e(t('common.passive')) ?></option></select></label>
      <div class="form-actions"><button class="btn" type="submit"><?= e(t('common.save')) ?></button></div>
    </form>
  </section>

  <div class="table-wrap"><table>
    <thead><tr><th><?= e(t('coupons.code')) ?></th><th><?= e(t('common.firm')) ?></th><th><?= e(t('coupons.discount')) ?></th><th><?= e(t('coupons.usage')) ?></th><th><?= e(t('coupons.dates')) ?></th><th><?= e(t('common.status')) ?></th><th><?= e(t('common.actions')) ?></th></tr></thead>
    <tbody>
    <?php if (!$rows): ?><tr><td colspan="7"><?= e(t('common.empty')) ?></td></tr><?php endif; ?>
    <?php foreach ($rows as $r):
        $active = (int)$r['is_active'] === 1;
        $off = array_filter([$r['discount_percent'] !== null ? '%' . $r['discount_percent'] : '', $r['discount_cents'] !== null ? money((int)$r['discount_cents']) : '']);
        $range = array_filter([$r['valid_from'] ? fmt_date($r['valid_from']) : '', $r['valid_until'] ? fmt_date($r['valid_until']) : '']); ?>
      <tr>
        <td><code><?= e($r['code']) ?></code></td>
        <td><?= e($r['firm_id'] === null ? t('coupons.global') : ($r['firm_name'] ?? '—')) ?></td>
        <td class="num"><?= e(implode(' + ', $off)) ?></td>
        <td class="num"><?= e($r['used_count']) ?> / <?= e($r['max_uses'] ?? '∞') ?></td>
        <td><?= e($range ? implode(' – ', $range) : '—') ?></td>
        <td><span class="badge badge-<?= $active ? 'good' : 'off' ?>"><?= e(t($active ? 'common.active' : 'common.passive')) ?></span></td>
        <td><div class="row-actions">
          <form method="post"><?= csrf_field() ?><input type="hidden" name="islem" value="durum"><input type="hidden" name="id" value="<?= e($r['id']) ?>"><input type="hidden" name="to" value="<?= $active ? '0' : '1' ?>"><button class="btn outline small" type="submit"><?= e(t($active ? 'common.disable' : 'common.enable')) ?></button></form>
          <form method="post" data-confirm="<?= e(t('coupons.confirm')) ?>"><?= csrf_field() ?><input type="hidden" name="islem" value="sil"><input type="hidden" name="id" value="<?= e($r['id']) ?>"><button class="btn danger small" type="submit"><?= e(t('common.delete')) ?></button></form>
        </div></td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?= pager_html('kuponlar', [], $page, $pages) ?>
</div>
<?php page_end();
