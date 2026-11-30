<?php
declare(strict_types=1);
require __DIR__ . '/../../inc/bootstrap.php';

require_role('admin');
$pdo = db();
$errors = [];

if (is_post()) {
    $act = input_str($_POST, 'act', 10);
    try {
        if ($act === 'promote') {
            promote_firm_admin($pdo, input_int($_POST, 'user_id'), input_int($_POST, 'firm_id'));
            flash('success', 'ok.promoted');
        } elseif ($act === 'demote') {
            demote_firm_admin($pdo, input_int($_POST, 'fa_user_id'));
            flash('success', 'ok.demoted');
        } else {
            render_error(400, 'err.bad_request');
        }
        redirect(url('admin_firma_adminleri'));
    } catch (DomainError $ex) {
        $errors = [$ex->key];
    }
}

$st = $pdo->prepare("SELECT f.id, f.name, (SELECT GROUP_CONCAT(u.name, ', ') FROM users u WHERE u.role='firm_admin' AND u.firm_id=f.id) AS admin_names
                     FROM firms f WHERE f.is_active=1 ORDER BY f.name");
$st->execute();
$firms = $st->fetchAll();
$st = $pdo->prepare("SELECT id, name, email FROM users WHERE role='user' AND is_active=1 ORDER BY name, email LIMIT 1000");
$st->execute();
$members = $st->fetchAll();
$st = $pdo->prepare("SELECT u.id, u.name, u.email, f.name AS firm_name FROM users u LEFT JOIN firms f ON f.id=u.firm_id
                     WHERE u.role='firm_admin' ORDER BY f.name, u.name, u.email");
$st->execute();
$admins = $st->fetchAll();

page_start(t('fadmin.title'));
?>
<div class="container section">
  <h1><?= e(t('fadmin.title')) ?></h1>
  <?= flashes_html() ?>
  <?= errors_html($errors) ?>

  <section class="card">
    <h2><?= e(t('fadmin.promote')) ?></h2>
    <p class="muted"><?= e(t('fadmin.one_rule')) ?></p>
    <form method="post" class="form-grid">
      <?= csrf_field() ?><input type="hidden" name="act" value="promote">
      <label><?= e(t('common.firm')) ?>
        <select name="firm_id" required><option value=""><?= e(t('fadmin.select')) ?></option>
          <?php foreach ($firms as $f): ?><option value="<?= e($f['id']) ?>"<?= $f['admin_names'] !== null ? ' disabled' : '' ?>><?= e($f['admin_names'] !== null ? t('fadmin.occupied', ['firm' => $f['name'], 'admin' => $f['admin_names']]) : $f['name']) ?></option><?php endforeach; ?></select></label>
      <label><?= e(t('fadmin.user')) ?>
        <select name="user_id" required><option value=""><?= e(t('fadmin.select')) ?></option>
          <?php foreach ($members as $m): ?><option value="<?= e($m['id']) ?>"><?= e($m['name'] . ' (' . $m['email'] . ')') ?></option><?php endforeach; ?></select></label>
      <div class="form-actions"><button class="btn" type="submit"><?= e(t('fadmin.promote_submit')) ?></button></div>
    </form>
  </section>

  <section class="card">
    <h2><?= e(t('fadmin.demote')) ?></h2>
    <form method="post" class="form-grid" data-confirm="<?= e(t('fadmin.demote_confirm')) ?>">
      <?= csrf_field() ?><input type="hidden" name="act" value="demote">
      <label><?= e(t('fadmin.admin')) ?>
        <select name="fa_user_id" required><option value=""><?= e(t('fadmin.select')) ?></option>
          <?php foreach ($admins as $a): ?><option value="<?= e($a['id']) ?>"><?= e($a['name'] . ' (' . $a['email'] . ') · ' . ($a['firm_name'] ?? '—')) ?></option><?php endforeach; ?></select></label>
      <div class="form-actions"><button class="btn danger" type="submit"><?= e(t('fadmin.demote_submit')) ?></button></div>
    </form>
  </section>
</div>
<?php page_end();
