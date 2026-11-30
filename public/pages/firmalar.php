<?php
declare(strict_types=1);
require __DIR__ . '/../../inc/bootstrap.php';

require_role('admin');
$pdo = db();
$errors = [];

if (is_post()) {
    $action = input_str($_POST, 'islem', 20);
    try {
        if ($action === 'firma_ekle') {
            $errors = create_firm($pdo, $_POST);
            if (!$errors) {
                flash('success', 'ok.firm_created');
                redirect(url('firmalar'));
            }
        } elseif ($action === 'firma_durum') {
            set_firm_active($pdo, input_int($_POST, 'id'), input_str($_POST, 'val', 1) === '1' ? 1 : 0);
            flash('success', 'ok.saved');
            redirect(url('firmalar'));
        } else {
            render_error(400, 'err.bad_request');
        }
    } catch (DomainError $ex) {
        $errors = [$ex->key];
    }
}

$st = $pdo->prepare("SELECT f.id, f.name, f.phone, f.email, f.is_active,
        (SELECT COUNT(*) FROM users u WHERE u.firm_id=f.id AND u.role='firm_admin') AS admin_count,
        (SELECT COUNT(*) FROM trips t WHERE t.firm_id=f.id) AS trip_count
    FROM firms f ORDER BY f.created_at DESC, f.id DESC");
$st->execute();
$rows = $st->fetchAll();
$adding = $errors && input_str($_POST, 'islem', 20) === 'firma_ekle';

page_start(t('firms.title'));
?>
<div class="container section">
  <h1><?= e(t('firms.title')) ?></h1>
  <?= flashes_html() ?>
  <?= errors_html($errors) ?>

  <section class="card">
    <h2><?= e(t('firms.add')) ?></h2>
    <form method="post" class="form-grid">
      <?= csrf_field() ?><input type="hidden" name="islem" value="firma_ekle">
      <label><?= e(t('firms.name')) ?><input name="name" required minlength="2" maxlength="120" value="<?= e($adding ? input_str($_POST, 'name', 120) : '') ?>"></label>
      <label><?= e(t('firms.phone')) ?><input name="phone" type="tel" maxlength="30" value="<?= e($adding ? input_str($_POST, 'phone', 30) : '') ?>"></label>
      <label><?= e(t('auth.email')) ?><input type="email" name="email" maxlength="200" value="<?= e($adding ? input_str($_POST, 'email', 200) : '') ?>"></label>
      <label><?= e(t('common.status')) ?><select name="is_active"><option value="1"><?= e(t('common.active')) ?></option><option value="0"><?= e(t('common.passive')) ?></option></select></label>
      <div class="form-actions">
        <button class="btn" type="submit"><?= e(t('common.save')) ?></button>
        <a href="<?= e(url('admin_firma_adminleri')) ?>"><?= e(t('firms.manage_admins')) ?></a>
      </div>
    </form>
  </section>

  <div class="table-wrap"><table>
    <thead><tr><th><?= e(t('common.firm')) ?></th><th><?= e(t('firms.contact')) ?></th><th><?= e(t('firms.admins')) ?></th><th><?= e(t('firms.trips')) ?></th><th><?= e(t('common.status')) ?></th><th><?= e(t('common.actions')) ?></th></tr></thead>
    <tbody>
    <?php if (!$rows): ?><tr><td colspan="6"><?= e(t('common.empty')) ?></td></tr><?php endif; ?>
    <?php foreach ($rows as $r):
        $active = (int)$r['is_active'] === 1; ?>
      <tr>
        <td><?= e($r['name']) ?></td>
        <td><?= e(trim((string)$r['phone'] . ' ' . (string)$r['email']) ?: '—') ?></td>
        <td class="num"><?= e($r['admin_count']) ?></td>
        <td class="num"><?= e($r['trip_count']) ?></td>
        <td><span class="badge badge-<?= $active ? 'good' : 'off' ?>"><?= e(t($active ? 'common.active' : 'common.passive')) ?></span></td>
        <td><div class="row-actions">
          <form method="post"><?= csrf_field() ?><input type="hidden" name="islem" value="firma_durum"><input type="hidden" name="id" value="<?= e($r['id']) ?>"><input type="hidden" name="val" value="<?= $active ? '0' : '1' ?>"><button class="btn outline small" type="submit"><?= e(t($active ? 'common.disable' : 'common.enable')) ?></button></form>
        </div></td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
</div>
<?php page_end();
