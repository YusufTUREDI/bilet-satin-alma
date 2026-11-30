<?php
declare(strict_types=1);
require __DIR__ . '/../../inc/bootstrap.php';

$isPost = is_post();
if (current_user()) {
    redirect(url(''));
}

$errors = [];
if ($isPost) {
    $result = attempt_login(db(), input_str($_POST, 'email', 200), input_password($_POST, 'password'));
    if ($result === 'ok') {
        redirect(safe_path($_POST['r'] ?? null, url('')));
    }
    if ($result === 'blocked') {
        http_response_code(429);
        $errors = ['err.too_many'];
    } else {
        $errors = ['err.login'];
    }
}
$back = safe_path($_GET['r'] ?? $_POST['r'] ?? null, '');

page_start(t('auth.login_title'));
?>
<div class="container narrow">
  <section class="card">
    <h1><?= e(t('auth.login_title')) ?></h1>
    <?= flashes_html() ?>
    <?= errors_html($errors) ?>
    <form method="post" class="stack">
      <?= csrf_field() ?>
      <?php if ($back !== ''): ?><input type="hidden" name="r" value="<?= e($back) ?>"><?php endif; ?>
      <label><?= e(t('auth.email')) ?><input type="email" name="email" required maxlength="200" autocomplete="username" autofocus value="<?= e(input_str($_POST, 'email', 200)) ?>"></label>
      <label><?= e(t('auth.password')) ?><input type="password" name="password" required maxlength="1000" autocomplete="current-password"></label>
      <div class="form-actions"><button class="btn block" type="submit"><?= e(t('auth.login_submit')) ?></button></div>
    </form>
    <p class="muted center"><?= e(t('auth.no_account')) ?> <a href="<?= e(url('register')) ?>"><?= e(t('nav.register')) ?></a></p>
  </section>
</div>
<?php page_end();
