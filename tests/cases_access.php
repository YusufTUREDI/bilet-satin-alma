<?php
declare(strict_types=1);

/** @var Env $env @var list<string> $pages @var int $future */

section('A01 Erişim matrisi (uç nokta x kimlik x yöntem)');
$roles = ['anon' => new Client(0), 'user' => as_user($env, 'usera'), 'firm' => as_user($env, 'firma'), 'firmx' => as_user($env, 'firmx'),
          'nofirm' => as_user($env, 'nofirm'), 'admin' => as_user($env, 'root')];
$env->resetRates();
$allow = [ // sayfa => GET ile 200 alan roller
    '404.php' => [], 'login.php' => ['anon'], 'register.php' => ['anon'], 'bilet_al.php' => ['anon', 'user'],
    'biletlerim.php' => ['user', 'firm', 'firmx', 'nofirm', 'admin'], 'profil.php' => ['user', 'firm', 'firmx', 'nofirm', 'admin'],
    'bilet_pdf.php' => [], 'bilet_iptal.php' => [], 'sefer_iptal.php' => [], 'cikis.php' => [], 'sefer_duzenle.php' => [],
    'kuponlar.php' => ['firm', 'firmx', 'admin'], 'firmalar.php' => ['admin'], 'admin_firma_adminleri.php' => ['admin'],
    'kullanici_listesi.php' => ['admin'], 'firma_sefer_ekle.php' => ['firm'], 'firma_sefer_listesi.php' => ['firm', 'firmx'],
];
check('matris tüm sayfaları kapsıyor', array_diff($pages, array_keys($allow)) === [] && array_diff(array_keys($allow), $pages) === [],
    implode(',', array_merge(array_diff($pages, array_keys($allow)), array_diff(array_keys($allow), $pages))));
foreach ($allow as $page => $ok) {
    foreach ($roles as $role => $c) {
        $s = $c->get("/pages/$page");
        $good = in_array($role, $ok, true) ? $s === 200 : in_array($s, [303, 403, 404, 405], true);
        check("GET $page / $role", $good, "durum $s");
        foreach (['PUT', 'DELETE', 'PATCH'] as $verb) {
            $s = $c->req($verb, "/pages/$page", 'x=1');
            check("$verb $page / $role reddedilir", in_array($s, [303, 403, 404, 405], true), "durum $s");
        }
    }
}

section('A01 CSRF: her POST uç noktası');
foreach ($pages as $page) {
    foreach (['user', 'firm', 'admin', 'anon'] as $role) {
        foreach ([[], ['csrf' => ''], ['csrf' => str_repeat('a', 64)], ['csrf' => ['x']]] as $i => $body) {
            $before = [$env->one('SELECT COUNT(*) FROM tickets'), $env->one('SELECT COUNT(*) FROM coupons'), $env->one('SELECT COUNT(*) FROM firms')];
            $s = $roles[$role]->req('POST', "/pages/$page", $body ?: 'islem=ekle&act=promote');
            $after = [$env->one('SELECT COUNT(*) FROM tickets'), $env->one('SELECT COUNT(*) FROM coupons'), $env->one('SELECT COUNT(*) FROM firms')];
            check("CSRF $page / $role #$i", in_array($s, [303, 400, 403, 404, 405], true) && $before === $after, "durum $s");
        }
    }
}
$c = $roles['user'];
check('GET ile çıkış yapılamaz', $c->get('/pages/cikis.php') === 405 && $c->get('/pages/profil.php') === 200);
$fresh = new Client(0);
check('oturumsuz boş token ile giriş reddedilir',
    $fresh->req('POST', '/pages/login.php', ['csrf' => '', 'email' => 'usera@bilet.test', 'password' => $env->password]) === 400);

section('A01 IDOR ve firma sınırları');
$a = $roles['user'];
$b = as_user($env, 'userb');
$a->post('/pages/bilet_al.php', ['trip_id' => $future, 'seat_no' => 5, 'price' => 10000]);
$ticketA = (int)$env->one('SELECT id FROM tickets WHERE user_id=? ORDER BY id DESC', [$env->uid('usera')]);
check('A bilet aldı', $ticketA > 0 && $a->location() === '/pages/biletlerim.php', $a->location());
check('A kendi PDF dosyasını alır', $a->get("/pages/bilet_pdf.php?id=$ticketA") === 200 && str_starts_with($a->body, '%PDF'), (string)$a->status);
check('B, A biletinin PDF dosyasını alamaz', $b->get("/pages/bilet_pdf.php?id=$ticketA") === 404 && !str_contains($b->body, '%PDF'));
check('admin, A biletinin PDF dosyasını alamaz', $roles['admin']->get("/pages/bilet_pdf.php?id=$ticketA") === 404);
$b->post('/pages/bilet_iptal.php', ['ticket_id' => $ticketA]);
check('B, A biletini iptal edemez', $env->one('SELECT status FROM tickets WHERE id=?', [$ticketA]) === 'purchased' && $env->credit('userb') === 100000);

$tripB = $env->trip(2, '+4 days');
$firmA = $roles['firm'];
check('A firması B seferini açamaz', $firmA->get("/pages/sefer_duzenle.php?id=$tripB") === 404);
$firmA->post('/pages/sefer_duzenle.php', ['id' => $tripB, 'from_city' => 'Hack', 'to_city' => 'Kent', 'depart_at' => date('Y-m-d\TH:i', strtotime('+9 days')), 'arrive_at' => '', 'price' => '1', 'seat_count' => 10]);
check('A firması B seferini düzenleyemez', $env->one('SELECT from_city FROM trips WHERE id=?', [$tripB]) === 'Testkent');
$firmA->post('/pages/sefer_iptal.php', ['id' => $tripB]);
check('A firması B seferini iptal edemez', $env->one('SELECT status FROM trips WHERE id=?', [$tripB]) === 'active');
$couponB = $env->coupon(2, 'FIRMBTEST', 10, null);
$couponG = $env->coupon(null, 'GLOBALTEST', 10, null);
foreach (['B' => $couponB, 'genel' => $couponG] as $label => $id) {
    foreach (['firm', 'nofirm', 'firmx'] as $role) {
        $roles[$role]->post('/pages/kuponlar.php', ['islem' => 'sil', 'id' => $id]);
        $roles[$role]->post('/pages/kuponlar.php', ['islem' => 'durum', 'id' => $id, 'to' => '0']);
    }
    check("başka firma $label kuponuna dokunamaz", (int)$env->one('SELECT is_active FROM coupons WHERE id=?', [$id]) === 1);
}
$firmA->post('/pages/kuponlar.php', ['islem' => 'ekle', 'firm_id' => 'global', 'code' => 'SCOPEHACK', 'discount_percent' => '90', 'is_active' => '1']);
check('firma yöneticisi genel kupon açamaz', (int)$env->one("SELECT firm_id FROM coupons WHERE code='SCOPEHACK'") === 1);
$roles['firmx']->post('/pages/firma_sefer_ekle.php', ['from_city' => 'Pasifkent', 'to_city' => 'Deneme', 'depart_at' => date('Y-m-d\TH:i', strtotime('+9 days')), 'price' => '10', 'seat_count' => 10]);
check('pasif firma sefer ekleyemez', (int)$env->one("SELECT COUNT(*) FROM trips WHERE from_city='Pasifkent'") === 0);
$a->post('/pages/admin_firma_adminleri.php', ['act' => 'promote', 'firm_id' => 1, 'user_id' => $env->uid('usera')]);
check('yolcu kendini yükseltemez', $env->one('SELECT role FROM users WHERE id=?', [$env->uid('usera')]) === 'user');
$a->post('/pages/profil.php', ['name' => 'Test usera', 'role' => 'admin', 'credit_cents' => '99999999', 'firm_id' => '1']);
check('profilde fazladan alanlar etkisiz', $env->one('SELECT role FROM users WHERE id=?', [$env->uid('usera')]) === 'user' && $env->credit('usera') === 90000);

section('A01 Yetki anında düşer');
$env->run("INSERT INTO firms(name, is_active) VALUES('Yöneticisiz Firma', 1)");
$emptyFirm = (int)$env->one("SELECT id FROM firms WHERE name='Yöneticisiz Firma'");
$roles['admin']->post('/pages/admin_firma_adminleri.php', ['act' => 'promote', 'firm_id' => $emptyFirm, 'user_id' => $env->uid('userc')]);
check('admin yükseltebilir', $env->one('SELECT role FROM users WHERE id=?', [$env->uid('userc')]) === 'firm_admin');
$cc = as_user($env, 'userc');
check('yeni firma yöneticisi girer', $cc->get('/pages/firma_sefer_listesi.php') === 200);
$roles['admin']->post('/pages/admin_firma_adminleri.php', ['act' => 'demote', 'fa_user_id' => $env->uid('userc')]);
check('düşürülen yönetici açık oturumla giremez', $cc->get('/pages/firma_sefer_listesi.php') === 403);
$env->run('UPDATE users SET is_active=0 WHERE id=?', [$env->uid('userc')]);
check('pasif kullanıcının oturumu düşer', $cc->get('/pages/profil.php') === 303);
$env->run('UPDATE users SET is_active=1 WHERE id=?', [$env->uid('userc')]);

section('A01 Açık yönlendirme');
foreach (['https://evil.example/', '//evil.example', '/\\evil.example', '\\\\evil.example', 'javascript:alert(1)', "/\tevil", "/ok\r\nX-Injected: 1", '/%0d%0aX-Injected:1', 'evil.example', '///evil.example'] as $r) {
    $x = new Client(1);
    $x->login('userb@bilet.test', $env->password, ['r' => $r]);
    $loc = $x->location();
    check('r=' . json_encode($r), $x->status === 303 && preg_match('#^/(?![/\\\\])#', $loc) === 1 && !isset($x->headers['x-injected']), $loc);
    $y = $roles['user'];
    $y->post('/pages/bilet_al.php', ['trip_id' => 0, 'back' => $r]);
    check('back=' . json_encode($r), preg_match('#^/(?![/\\\\])#', $y->location()) === 1, $y->location());
    $env->resetRates();
}

section('A01/A02 Belge kökü dışı dosyalar');
$anon = new Client(0);
foreach (['/var/bilet.sqlite', '/../var/bilet.sqlite', '/..%2fvar/bilet.sqlite', '/%2e%2e/var/bilet.sqlite', '/inc/config.php', '/../inc/config.php', '/inc/lang/tr.php',
          '/.git/config', '/../.git/config', '/vendor/autoload.php', '/composer.json', '/composer.lock', '/README.md', '/dockerfile', '/docker-compose.yml', '/tests/lib.php',
          '/pages/setup.php', '/pages/bilet_ara.php', '/pages/sefer_detay.php', '/var/log/security.log', '/..\\var\\bilet.sqlite'] as $path) {
    curl_setopt($anon->ch, CURLOPT_PATH_AS_IS, true);
    $s = $anon->get($path);
    $leak = str_contains($anon->body, 'SQLite format') || str_contains($anon->body, '<?php') || str_contains($anon->body, '[core]') || str_contains($anon->body, '"require"');
    check("sızıntı yok $path", !$leak && ($s === 404 || $s === 400 || str_contains($anon->body, 'searchbar')), "durum $s");
}
