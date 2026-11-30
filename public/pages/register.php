<?php
declare(strict_types=1);
require __DIR__ . '/../../inc/bootstrap.php';

$isPost = is_post();
if (current_user()) {
    redirect(url(''));
}

$errors = [];
if ($isPost) {
    $errors = register_user(db(), $_POST);
    if (!$errors) {
        flash('success', 'ok.registered');
        redirect(url('login'));
    }
}

page_start(t('auth.register_title'));
?>
<div class="container narrow">
  <section class="card">
    <h1><?= e(t('auth.register_title')) ?></h1>
    <?= errors_html($errors) ?>
    <form method="post" class="stack">
      <?= csrf_field() ?>
      <label><?= e(t('auth.name')) ?><input name="name" required minlength="2" maxlength="80" autocomplete="name" autofocus value="<?= e(input_str($_POST, 'name', 80)) ?>"></label>
      <label><?= e(t('auth.email')) ?><input type="email" name="email" required maxlength="200" autocomplete="email" value="<?= e(input_str($_POST, 'email', 200)) ?>"></label>
      <label><?= e(t('auth.password')) ?><input type="password" name="password" required minlength="8" maxlength="72" autocomplete="new-password"><span class="hint"><?= e(t('auth.password_hint')) ?></span></label>
      <label><?= e(t('auth.password2')) ?><input type="password" name="password2" required minlength="8" maxlength="72" autocomplete="new-password"></label>
      <div class="form-actions"><button class="btn block" type="submit"><?= e(t('auth.register_submit')) ?></button></div>
    </form>
    <p class="muted center"><?= e(t('auth.have_account')) ?> <a href="<?= e(url('login')) ?>"><?= e(t('nav.login')) ?></a></p>
  </section>
</div>
<?php page_end();
