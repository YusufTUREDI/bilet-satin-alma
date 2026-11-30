<?php
declare(strict_types=1);

/** @var Env $env @var list<string> $pages */

$env->resetRates();

section('A07 Kaba kuvvet kilidi');
$codes = [];
for ($i = 0; $i < 7; $i++) {
    $c = new Client($i); // her denemede yeni oturum, çerez yok
    $codes[] = $c->login('usera@bilet.test', 'yanlis-sifre');
}
check('çerezsiz 5 denemeden sonra kilit', array_slice($codes, 0, 5) === array_fill(0, 5, 200) && $codes[5] === 429 && $codes[6] === 429, implode(',', $codes));
$c = new Client(0);
check('kilitliyken doğru şifre de geçmez', $c->login('usera@bilet.test', $env->password) === 429);
$c->login('USERA@bilet.test', 'x');
check('büyük/küçük harf kilidi aşmaz', $c->status === 429);
$c->login('userb@bilet.test', $env->password);
check('diğer hesap etkilenmez', $c->status === 303);
$env->resetRates();

$clients = [];
for ($i = 0; $i < 16; $i++) {
    $c = new Client($i);
    $t = $c->token();
    $c->prepare('POST', '/pages/login.php', ['csrf' => $t, 'email' => 'userb@bilet.test', 'password' => 'yanlis']);
    $clients[] = $c;
}
parallel($clients);
$tried = count(array_filter($clients, static fn(Client $c): bool => $c->status === 200));
check('paralel denemeler sınırı aşamaz', $tried === 5, "$tried deneme işlendi");
$env->resetRates();

section('A07 Kullanıcı numaralandırma');
$x = new Client(0);
$x->login('usera@bilet.test', 'yanlis');
$known = preg_match('/<div class="alert.*?<\/div>/s', $x->body, $m) ? $m[0] : '';
$y = new Client(0);
$y->login('yok-boyle-biri@bilet.test', 'yanlis');
$unknown = preg_match('/<div class="alert.*?<\/div>/s', $y->body, $m) ? $m[0] : '';
check('var olan ve olmayan hesap aynı mesajı alır', $known !== '' && $known === $unknown);
$env->run('UPDATE users SET is_active=0 WHERE id=?', [$env->uid('userc')]);
$z = new Client(0);
$z->login('userc@bilet.test', $env->password);
check('pasif hesap giremez', $z->status === 200 && $z->get('/pages/profil.php') === 303);
$env->run('UPDATE users SET is_active=1 WHERE id=?', [$env->uid('userc')]);
$env->resetRates();

section('A07 Oturum');
$c = new Client(0);
$c->get('/pages/login.php');
$before = $c->sid();
$c->login('usera@bilet.test', $env->password);
$after = $c->sid();
check('girişte oturum kimliği yenilenir', $before !== '' && $after !== '' && $before !== $after);
$old = new Client(0);
curl_setopt($old->ch, CURLOPT_COOKIE, "bilet_sid=$before");
check('eski oturum kimliği yetkisiz', $old->get('/pages/profil.php') === 303);
$fix = new Client(0);
curl_setopt($fix->ch, CURLOPT_COOKIE, 'bilet_sid=saldirganinsectigikimlik12345');
$fix->get('/pages/login.php');
check('dışarıdan verilen oturum kimliği kabul edilmez', $fix->sid() !== '' && $fix->sid() !== 'saldirganinsectigikimlik12345');
$anon = new Client(0);
$anon->get('/pages/login.php');
$cookie = strtolower(implode(' ', $anon->headers['set-cookie'] ?? []));
check('çerez HttpOnly + SameSite', str_contains($cookie, 'httponly') && str_contains($cookie, 'samesite=lax'), $cookie);
$sid = $c->sid();
$c->post('/pages/cikis.php');
check('çıkış çalışır', $c->get('/pages/profil.php') === 303);
$replay = new Client(0);
curl_setopt($replay->ch, CURLOPT_COOKIE, "bilet_sid=$sid");
check('çıkıştan sonra eski çerez geçersiz', $replay->get('/pages/profil.php') === 303);

$deep = new Client(0);
$deep->get('/pages/bilet_pdf.php?id=7');
$deep->login('usera@bilet.test', $env->password, ['r' => '/pages/bilet_pdf.php?id=7']);
check('girişten sonra istenen sayfaya dönülür', $deep->location() === '/pages/bilet_pdf.php?id=7', $deep->location());

section('A07 Şifre kuralları ve değişimi');
foreach (['kisa1', '123456789', 'password', str_repeat('ğ', 40)] as $weak) {
    $r = new Client(1);
    $r->post('/pages/register.php', ['name' => 'Zayıf Şifre', 'email' => 'zayif@bilet.test', 'password' => $weak, 'password2' => $weak]);
    check('zayıf/uzun şifre reddedilir: ' . mb_substr($weak, 0, 9), $env->uid('zayif') === 0);
}
$one = as_user($env, 'userc', 0);
$two = as_user($env, 'userc', 1);
$new = 'Yeni-' . bin2hex(random_bytes(6));
$one->post('/pages/profil.php', ['name' => 'Test userc', 'curpass' => 'yanlis', 'newpass' => $new, 'newpass2' => $new]);
check('yanlış mevcut şifreyle değişmez', $two->get('/pages/profil.php') === 200 && $one->status === 200);
$one->post('/pages/profil.php', ['name' => 'Test userc', 'curpass' => '', 'newpass' => $new, 'newpass2' => $new]);
check('mevcut şifre boşken değişmez', password_verify($env->password, (string)$env->one('SELECT password_hash FROM users WHERE id=?', [$env->uid('userc')])));
$one->post('/pages/profil.php', ['name' => 'Test userc', 'curpass' => $env->password, 'newpass' => $new, 'newpass2' => $new]);
check('şifre değişir', $one->status === 303 && $one->get('/pages/profil.php') === 200, (string)$one->status);
check('diğer oturum düşer', $two->get('/pages/profil.php') === 303);
check('şifre bcrypt ile saklanır (A04)', str_starts_with((string)$env->one('SELECT password_hash FROM users WHERE id=?', [$env->uid('userc')]), '$2y$'));
for ($i = 0; $i < 7; $i++) {
    $one->post('/pages/profil.php', ['name' => 'Test userc', 'curpass' => "yanlis$i", 'newpass' => 'Baska-Sifre-77', 'newpass2' => 'Baska-Sifre-77']);
}
$one->post('/pages/profil.php', ['name' => 'Test userc', 'curpass' => $new, 'newpass' => 'Baska-Sifre-77', 'newpass2' => 'Baska-Sifre-77']);
check('mevcut şifre denemesi de kilitlenir', password_verify($new, (string)$env->one('SELECT password_hash FROM users WHERE id=?', [$env->uid('userc')])));
$env->resetRates();

section('A02 Güvenlik başlıkları');
$u = as_user($env, 'usera');
foreach (array_merge(['../index.php'], $pages) as $page) {
    $path = $page === '../index.php' ? '/' : "/pages/$page";
    foreach (['anon' => new Client(0), 'user' => $u] as $role => $c) {
        $c->get($path);
        $h = $c->headers;
        $ok = isset($h['content-security-policy'], $h['x-frame-options'], $h['x-content-type-options'], $h['referrer-policy'], $h['permissions-policy'])
            && !isset($h['x-powered-by']) && str_contains(implode($h['cache-control'] ?? []), 'no-store');
        check("başlıklar $path / $role ({$c->status})", $ok, implode(',', array_keys($h)));
    }
}

section('A09 Günlük');
$log = $env->log();
foreach (['login_failed', 'login_blocked', 'login_ok', 'csrf_rejected', 'access_denied', 'ticket_purchased', 'role_promoted', 'role_demoted', 'password_changed', 'register_ok'] as $ev) {
    check("günlükte $ev", str_contains($log, "\"event\":\"$ev\""));
}
check('günlükte şifre, e-posta, oturum yok', !str_contains($log, $env->password) && !str_contains($log, '@bilet.test') && !str_contains($log, $sid));
check('günlük satırları geçerli JSON (satır enjeksiyonu yok)', array_filter(explode("\n", trim($log)), static fn(string $l): bool => !is_array(json_decode($l, true))) === []);
