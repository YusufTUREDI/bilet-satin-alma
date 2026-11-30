<?php
declare(strict_types=1);
require __DIR__ . '/../../inc/bootstrap.php';

$u = require_login();
$errors = [];
if (is_post()) {
    $errors = update_profile(db(), $u, $_POST);
    if (!$errors) {
        flash('success', 'ok.saved');
        redirect(url('profil'));
    }
}
$name = $errors ? input_str($_POST, 'name', 80) : $u['name'];

page_start(t('profile.title'));
?>
<div class="container narrow">
  <section class="card">
    <h1><?= e(t('profile.title')) ?></h1>
    <?= flashes_html() ?>
    <?= errors_html($errors) ?>
    <form method="post" class="stack">
      <?= csrf_field() ?>
      <label><?= e(t('auth.name')) ?><input name="name" required minlength="2" maxlength="80" autocomplete="name" value="<?= e($name) ?>"></label>
      <label><?= e(t('auth.email')) ?><input type="email" value="<?= e($u['email']) ?>" disabled></label>
      <h2><?= e(t('profile.change_password')) ?></h2>
      <p class="muted"><?= e(t('profile.password_note')) ?></p>
      <label><?= e(t('profile.current')) ?><input type="password" name="curpass" maxlength="1000" autocomplete="current-password"></label>
      <label><?= e(t('profile.new')) ?><input type="password" name="newpass" maxlength="72" autocomplete="new-password"><span class="hint"><?= e(t('auth.password_hint')) ?></span></label>
      <label><?= e(t('profile.new2')) ?><input type="password" name="newpass2" maxlength="72" autocomplete="new-password"></label>
      <div class="form-actions"><button class="btn" type="submit"><?= e(t('common.save')) ?></button></div>
    </form>
  </section>
</div>
<?php page_end();
