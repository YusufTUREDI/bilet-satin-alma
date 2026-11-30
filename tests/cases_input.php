<?php
declare(strict_types=1);

/** @var Env $env @var list<string> $pages @var int $future */

$env->resetRates();
$user = as_user($env, 'userb');
$firm = as_user($env, 'firma');
$admin = as_user($env, 'root');
$anon = new Client(0);

section('A05 SQL enjeksiyonu');
$sqli = ["' OR '1'='1", "1' UNION SELECT password_hash FROM users--", "'; DROP TABLE users;--", '1 OR 1=1', "%' OR 1=1 --", '" OR ""="', "\\'", "1) OR (1=1"];
$targets = [
    [$anon, '/pages/bilet_al.php', ['from_city', 'to_city', 'date', 'sort', 'open', 'firm[]', 'slot[]']],
    [$firm, '/pages/firma_sefer_listesi.php', ['from_city', 'to_city', 'date_min', 'date_max', 'status', 'p']],
    [$firm, '/pages/kuponlar.php', ['p', 'code']],
    [$admin, '/pages/kullanici_listesi.php', ['p']],
    [$user, '/pages/bilet_pdf.php', ['id']],
    [$firm, '/pages/sefer_duzenle.php', ['id']],
];
$hashes = $env->db()->query('SELECT password_hash FROM users')->fetchAll(PDO::FETCH_COLUMN);
foreach ($targets as [$c, $path, $fields]) {
    foreach ($fields as $f) {
        foreach ($sqli as $p) {
            $s = $c->get($path . '?' . rawurlencode($f) . '=' . rawurlencode($p));
            $leak = array_filter($hashes, static fn(string $h): bool => str_contains($c->body, $h));
            check("SQLi GET $path $f", $s < 500 && !$leak && !str_contains($c->body, 'SQLSTATE'), "durum $s");
        }
    }
}
foreach ($sqli as $p) {
    $x = new Client(2);
    $x->login("usera@bilet.test$p", $p);
    check('SQLi giriş e-postası', $x->status === 200 || $x->status === 429, (string)$x->status);
    $x->login('usera@bilet.test', $p);
    check('SQLi giriş şifresi', $x->location() === '' && $x->status < 500);
    $user->post('/pages/bilet_al.php', ['trip_id' => $p, 'seat_no' => $p, 'coupon' => $p, 'price' => $p]);
    check('SQLi satın alma', $user->status < 500 && $user->location() !== '/pages/biletlerim.php');
    $user->post('/pages/bilet_iptal.php', ['ticket_id' => $p]);
    check('SQLi iptal', $user->status === 303);
    $env->resetRates();
}
check('başka firmanın seferi LIKE ile sızmaz', $firm->get('/pages/firma_sefer_listesi.php?from_city=%25') === 200
    && !str_contains($firm->body, 'sefer_duzenle.php?id=' . $env->one("SELECT id FROM trips WHERE firm_id=2 AND status='active' ORDER BY id DESC") . '"'));
check('users tablosu yerinde', (int)$env->one('SELECT COUNT(*) FROM users') >= 9);

section('A05 XSS');
$xss = '<script>alert(1)</script>"\'><img src=x onerror=alert(1)>';
$raw = static fn(string $body): bool => str_contains($body, '<script>alert(1)') || str_contains($body, '<img src=x');
foreach (['/pages/bilet_al.php?from_city=', '/pages/bilet_al.php?to_city=', '/pages/bilet_al.php?date=', '/pages/bilet_al.php?sort=', '/pages/login.php?r=', '/pages/bilet_al.php?lang=',
          '/index.php?lang=', '/pages/bilet_al.php?x=', '/pages/login.php/', '/pages/bilet_al.php?firm[]=', '/pages/bilet_al.php?firm[a][b]=', '/pages/bilet_al.php?slot[]='] as $p) {
    $anon->get($p . rawurlencode($xss));
    check("yansıyan XSS $p", !$raw($anon->body) && $anon->status < 500, "durum {$anon->status}");
}
$r = new Client(3);
$r->post('/pages/register.php', ['name' => $xss, 'email' => 'xss@bilet.test', 'password' => $env->password, 'password2' => $env->password]);
check('XSS adıyla kayıt', $env->uid('xss') > 0, (string)$r->status);
$env->run('UPDATE firms SET name=? WHERE id=2', [$xss]);
$env->run("UPDATE trips SET from_city=? WHERE firm_id=1 AND id=?", [$xss, $env->trip(1, '+2 days')]);
$env->run('INSERT INTO trips(firm_id, from_city, to_city, depart_at, price_cents, seat_count) VALUES(1,?,?,?,100,10)', [$xss, $xss, date('Y-m-d H:i', strtotime('+2 days'))]);
$tx = (int)$env->one('SELECT MAX(id) FROM trips');
$xu = new Client(3);
$xu->login('xss@bilet.test', $env->password);
$xu->post('/pages/bilet_al.php', ['trip_id' => $tx, 'seat_no' => 1, 'price' => 100]);
foreach ([[$anon, '/'], [$anon, '/pages/bilet_al.php'], [$xu, '/pages/biletlerim.php'], [$xu, '/pages/profil.php'], [$firm, '/pages/firma_sefer_listesi.php'], [$firm, "/pages/sefer_duzenle.php?id=$tx"],
          [$admin, '/pages/kullanici_listesi.php'], [$admin, '/pages/firmalar.php'], [$admin, '/pages/admin_firma_adminleri.php'], [$admin, '/pages/kuponlar.php']] as [$c, $p]) {
    check("saklanan XSS $p", $c->get($p) === 200 && !$raw($c->body), "durum {$c->status}");
}
$tk = (int)$env->one('SELECT MAX(id) FROM tickets WHERE user_id=?', [$env->uid('xss')]);
check('XSS içerikli bilet PDF üretir', $xu->get("/pages/bilet_pdf.php?id=$tk") === 200 && str_starts_with($xu->body, '%PDF'), (string)$xu->status);
$env->run('UPDATE firms SET name=? WHERE id=2', ['Firma B']);
$env->run('DELETE FROM tickets WHERE trip_id=?', [$tx]);
$env->run('DELETE FROM trips WHERE from_city=?', [$xss]);
$anon->get('/');
check('CSP gevşetilmemiş', !str_contains($anon->headers['content-security-policy'][0] ?? 'unsafe', 'unsafe'));

section('A10 Bozuk girdiler 500 üretmez');
$junk = [['csrf' => ''], ['name' => ['a']], ['email' => ['x' => ['y']], 'password' => ['z']], ['trip_id' => ['1'], 'seat_no' => '-1', 'price' => '1e9'], ['id' => '99999999999999999999', 'to' => ['1']],
         ['islem' => ['ekle']], ['islem' => 'ekle', 'code' => "A\0B", 'discount_percent' => 'NaN', 'discount_amount' => '1e9', 'valid_from' => '2026-02-31', 'max_uses' => '-5'],
         ['act' => 'promote', 'firm_id' => 'x', 'user_id' => '-1'], ['from_city' => "\xff\xfe", 'to_city' => str_repeat('A', 100000), 'depart_at' => '0000-00-00 00:00', 'price' => '-1', 'seat_count' => '1e3'],
         ['back' => ['x']], ['r' => ['x']]];
foreach ([[$anon, 'anon'], [$user, 'user'], [$firm, 'firm'], [$admin, 'admin']] as [$c, $label]) {
    foreach ($pages as $page) {
        if ($page === 'cikis.php') {
            continue;
        }
        foreach ($junk as $i => $body) {
            $s = $c->post("/pages/$page", $body);
            check("bozuk POST $page / $label #$i", $s < 500, "durum $s");
            $s = $c->get("/pages/$page?" . http_build_query($body));
            check("bozuk GET $page / $label #$i", $s < 500, "durum $s");
        }
    }
    $env->resetRates();
}
check('strtotime hatası yok: geçersiz tarihli kupon oluşmadı', (int)$env->one("SELECT COUNT(*) FROM coupons WHERE valid_from LIKE '1970%' OR valid_from='2026-02-31'") === 0);
foreach (['-5', '0', '1e9', 'abc', '99999999', '1,999', '0x10', ' '] as $price) {
    $firm->post('/pages/firma_sefer_ekle.php', ['from_city' => 'Fiyatkent', 'to_city' => 'Deneme', 'depart_at' => date('Y-m-d\TH:i', strtotime('+9 days')), 'arrive_at' => '', 'price' => $price, 'seat_count' => 10]);
}
check('geçersiz fiyatla sefer açılmaz', (int)$env->one("SELECT COUNT(*) FROM trips WHERE from_city='Fiyatkent'") === 0);
$firm->post('/pages/firma_sefer_ekle.php', ['from_city' => 'Fiyatkent', 'to_city' => 'Deneme', 'depart_at' => date('Y-m-d\TH:i', strtotime('+9 days')), 'arrive_at' => '', 'price' => '1.299,90', 'seat_count' => 10]);
check('geçerli fiyat doğru kuruşa çevrilir', (int)$env->one("SELECT price_cents FROM trips WHERE from_city='Fiyatkent'") === 129990);

section('A10/A02 Veritabanı arızası');
file_put_contents($env->dir . '/broken.sqlite', str_repeat('bozuk', 2000));
$p = $env->serve(BASE_PORT + 20, $env->dir . '/broken.sqlite');
usleep(800000);
$bad = new Client(0);
$bad->base = 'http://127.0.0.1:' . (BASE_PORT + 20);
foreach (['/', '/pages/bilet_al.php', '/pages/login.php'] as $path) {
    $s = $bad->get($path);
    $leak = preg_match('/sqlite|SQLSTATE|PDO|Stack trace|on line \d|[A-Z]:\\\\/i', $bad->body);
    check("arızada $path ayrıntı sızdırmaz", $s < 600 && !$leak && ($path !== '/' || $s === 500), "durum $s " . substr($bad->body, 0, 120));
}
proc_terminate($p);
proc_close($p);
