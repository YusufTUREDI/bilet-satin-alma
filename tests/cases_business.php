<?php
declare(strict_types=1);

/** @var Env $env */

$env->resetRates();
$env->setCredit('usera', 100000);
$env->setCredit('userb', 100000);
$buy = static fn(Client $c, int $trip, int|string $seat, int|string $price = 10000, string $coupon = ''): bool
    => $c->post('/pages/bilet_al.php', ['trip_id' => $trip, 'seat_no' => $seat, 'price' => $price, 'coupon' => $coupon]) === 303
       && $c->location() === '/pages/biletlerim.php';
$a = as_user($env, 'usera');
$firm = as_user($env, 'firma');

section('A06 Satın alma kuralları');
$t = $env->trip(1, '+5 days');
check('gelecek sefer alınır', $buy($a, $t, 1) && $env->credit('usera') === 90000);
check('geçmiş sefer alınamaz', !$buy($a, $env->trip(1, '-1 hour'), 1));
check('pasif firmanın seferi alınamaz', !$buy($a, $env->trip((int)$env->one("SELECT id FROM firms WHERE is_active=0"), '+5 days'), 1));
foreach ([0, 41, -1, '1.5', '1e1', ''] as $s) {
    check('geçersiz koltuk ' . $s, !$buy($a, $t, $s));
}
check('dolu koltuk alınamaz', !$buy($a, $t, 1));
foreach ([1, 0, -10000, 9999, ''] as $p) {
    check('fiyat oynama ' . $p, !$buy($a, $t, 2, $p));
}
check('kurallar bakiyeyi değiştirmedi', $env->credit('usera') === 90000);
$env->setCredit('usera', 9999);
check('yetersiz bakiye', !$buy($a, $t, 2) && $env->credit('usera') === 9999);
$env->setCredit('usera', 100000);
check('firma yöneticisi bilet alamaz', !$buy($firm, $t, 3) && $firm->status === 403);

section('A06 Kuponlar');
$env->coupon(1, 'YUZDE10', 10, null);
$env->coupon(2, 'DIGERFIRMA', 50, null);
$env->coupon(null, 'BUYUKTUTAR', null, 9999999);
$env->coupon(null, 'TEKSEFER', 10, null, 1);
check('yüzde indirimi', $buy($a, $t, 4, 10000, 'yuzde10') && $env->credit('usera') === 91000);
check('başka firmanın kuponu geçmez', !$buy($a, $t, 5, 10000, 'DIGERFIRMA'));
check('indirim fiyatı eksiye düşürmez', $buy($a, $t, 6, 10000, 'BUYUKTUTAR') && $env->credit('usera') === 91000);
check('limitli kupon bir kez', $buy($a, $t, 7, 10000, 'TEKSEFER') && !$buy($a, $t, 8, 10000, 'TEKSEFER'));
$env->resetRates();
for ($i = 0; $i < 16; $i++) {
    $buy($a, $t, 9, 10000, "TAHMIN$i");
}
check('kupon tahmini sınırlanır', !$buy($a, $t, 9, 10000, 'YUZDE10'));
$anon = new Client(0);
$anon->get('/pages/bilet_al.php');
check('kupon kodları herkese gösterilmez', !str_contains($anon->body, 'YUZDE10') && !str_contains($anon->body, 'SIBERVATAN'));
$env->resetRates();

section('A06 İptal ve iade');
$soon = $env->trip(1, '+50 minutes');
check('yakın sefer alınır', $buy($a, $soon, 1));
$late = (int)$env->one('SELECT MAX(id) FROM tickets');
$a->post('/pages/bilet_iptal.php', ['ticket_id' => $late]);
check('son 1 saatte iptal edilemez', $env->one('SELECT status FROM tickets WHERE id=?', [$late]) === 'purchased');
check('normal bilet alındı', $buy($a, $t, 20));
$k = (int)$env->one('SELECT MAX(id) FROM tickets');
$credit = $env->credit('usera');
$a->post('/pages/bilet_iptal.php', ['ticket_id' => $k]);
$a->post('/pages/bilet_iptal.php', ['ticket_id' => $k]);
check('iade bir kez yapılır', $env->credit('usera') === $credit + 10000);
check('iptal edilen koltuk yeniden satılır', $buy($a, $t, 20));

section('A06 Sefer düzenleme ve iptali');
$ts = $env->trip(1, '+6 days', 5000);
$row = static fn(int $id): array => $env->db()->query("SELECT * FROM trips WHERE id=$id")->fetch();
check('bilet satıldı', $buy($a, $ts, 30, 5000));
$base = ['id' => $ts, 'from_city' => 'Testkent', 'to_city' => 'Deneme', 'depart_at' => str_replace(' ', 'T', $row($ts)['depart_at']), 'arrive_at' => '', 'price' => '50', 'seat_count' => 40];
$firm->post('/pages/sefer_duzenle.php', [...$base, 'from_city' => 'Baska']);
check('satılmış seferin güzergâhı değişmez', $row($ts)['from_city'] === 'Testkent');
$firm->post('/pages/sefer_duzenle.php', [...$base, 'seat_count' => 10]);
check('koltuk sayısı satılanın altına inmez', (int)$row($ts)['seat_count'] === 40);
$firm->post('/pages/sefer_duzenle.php', [...$base, 'status' => 'cancelled']);
check('düzenleme formu seferi iptal edemez', $row($ts)['status'] === 'active');
$firm->post('/pages/sefer_duzenle.php', [...$base, 'price' => '75']);
check('fiyat güncellenir', (int)$row($ts)['price_cents'] === 7500, $firm->status . ' ' . $row($ts)['price_cents']);
check('eski fiyatla satın alma durur', !$buy($a, $ts, 31, 5000));
$credit = $env->credit('usera');
$firm->post('/pages/sefer_iptal.php', ['id' => $ts]);
$firm->post('/pages/sefer_iptal.php', ['id' => $ts]);
check('sefer iptali bileti bir kez iade eder', $row($ts)['status'] === 'cancelled' && $env->credit('usera') === $credit + 5000);

section('Yönetici işlevleri (olumlu yol)');
$admin = as_user($env, 'root');
check('admin ana sayfası firmalara gider', $admin->get('/') === 303 && $admin->location() === '/pages/firmalar.php', $admin->location());
check('firma yöneticisi seferlerine gider', $firm->get('/') === 303 && $firm->location() === '/pages/firma_sefer_listesi.php', $firm->location());
check('yolcu ana sayfada kalır', $a->get('/') === 200);
$admin->post('/pages/firmalar.php', ['islem' => 'firma_ekle', 'name' => 'Yeni Test Firma', 'phone' => '0312 000 00 00', 'email' => 'f@bilet.test', 'is_active' => '1']);
$nf = (int)$env->one("SELECT id FROM firms WHERE name='Yeni Test Firma'");
check('admin firma ekler', $nf > 0 && $admin->status === 303);
$nt = $env->trip($nf, '+8 days');
check('yeni firmanın seferi satılır', $buy($a, $nt, 1));
$admin->post('/pages/firmalar.php', ['islem' => 'firma_durum', 'id' => $nf, 'val' => '0']);
$list = new Client(0);
$list->get('/pages/bilet_al.php');
check('pasif firma satıştan çıkar', !str_contains($list->body, 'Yeni Test Firma') && !$buy($a, $nt, 2));
$admin->post('/pages/firmalar.php', ['islem' => 'firma_durum', 'id' => $nf, 'val' => '1']);
$list->get('/pages/bilet_al.php');
check('aktif firma satışa döner', str_contains($list->body, 'Yeni Test Firma') && $buy($a, $nt, 2));
$admin->post('/pages/kuponlar.php', ['islem' => 'ekle', 'firm_id' => 'global', 'code' => 'ADMINGENEL', 'discount_percent' => '25', 'is_active' => '1']);
check('admin genel kupon açar', $env->one("SELECT firm_id IS NULL FROM coupons WHERE code='ADMINGENEL'") == 1);
check('genel kupon her firmada geçer', $buy($a, $nt, 3, 10000, 'ADMINGENEL') && (int)$env->one('SELECT price_cents FROM tickets ORDER BY id DESC') === 7500);
$firm->post('/pages/kuponlar.php', ['islem' => 'ekle', 'code' => 'FIRMAKENDI', 'discount_amount' => '12,50', 'is_active' => '0']);
$fc = (int)$env->one("SELECT id FROM coupons WHERE code='FIRMAKENDI' AND firm_id=1 AND discount_cents=1250 AND is_active=0");
check('firma kendi kuponunu pasif açar', $fc > 0);
$firm->post('/pages/kuponlar.php', ['islem' => 'durum', 'id' => $fc, 'to' => '1']);
check('firma kendi kuponunu aktifleştirir', (int)$env->one('SELECT is_active FROM coupons WHERE id=?', [$fc]) === 1);
$firm->post('/pages/kuponlar.php', ['islem' => 'sil', 'id' => $fc]);
check('firma kendi kuponunu siler', (int)$env->one('SELECT COUNT(*) FROM coupons WHERE id=?', [$fc]) === 0);
$env->resetRates();

section('Bir firmada tek yönetici');
$soloFirm = $nf;
$admins = static fn(int $firm): int => (int)$env->one("SELECT COUNT(*) FROM users WHERE role='firm_admin' AND firm_id=?", [$firm]);
$promote = static fn(string $who): int => $admin->post('/pages/admin_firma_adminleri.php', ['act' => 'promote', 'firm_id' => $soloFirm, 'user_id' => $env->uid($who)]);
$promote('userb');
check('boş firmaya yönetici atanır', $admins($soloFirm) === 1 && $admin->status === 303);
$promote('userc');
check('ikinci yönetici reddedilir', $admins($soloFirm) === 1 && $env->one('SELECT role FROM users WHERE id=?', [$env->uid('userc')]) === 'user');
check('ret sebebi gösterilir', str_contains($admin->body, 'zaten bir yöneticisi var'));
$env->run('UPDATE users SET is_active=0 WHERE id=?', [$env->uid('userb')]);
$promote('userc');
check('pasif hesaplı yönetici de yeri doldurur', $admins($soloFirm) === 1);
$admin->get('/pages/admin_firma_adminleri.php');
check('pasif hesaplı yönetici geri alınabilir listede', str_contains($admin->body, 'userb@bilet.test'));
$env->run('UPDATE users SET is_active=1 WHERE id=?', [$env->uid('userb')]);
$admin->post('/pages/admin_firma_adminleri.php', ['act' => 'demote', 'fa_user_id' => $env->uid('userb')]);
$promote('userc');
check('eski yönetici alınınca yenisi atanır', $admins($soloFirm) === 1 && (int)$env->one('SELECT firm_id FROM users WHERE id=?', [$env->uid('userc')]) === $soloFirm);
$admin->post('/pages/admin_firma_adminleri.php', ['act' => 'demote', 'fa_user_id' => $env->uid('userc')]);
$sessions = [];
for ($i = 0; $i < 8; $i++) {
    $c = as_user($env, 'root', $i);
    $c->prepare('POST', '/pages/admin_firma_adminleri.php', ['csrf' => $c->token(), 'act' => 'promote', 'firm_id' => $soloFirm, 'user_id' => $env->uid($i % 2 ? 'userb' : 'userc')]);
    $sessions[] = $c;
}
parallel($sessions);
check('paralel atamada da tek yönetici', $admins($soloFirm) === 1 && max(array_map(static fn(Client $c): int => $c->status, $sessions)) < 500, (string)$admins($soloFirm));
$env->run("UPDATE users SET role='user', firm_id=NULL WHERE email IN ('userb@bilet.test','userc@bilet.test')");
$env->resetRates();

section('A06/A10 Yarış durumları (4 sunucu, 16 paralel istek)');
$race = static function (array $sessions, callable $body, string $path): void {
    foreach ($sessions as $i => $c) {
        $c->prepare('POST', $path, ['csrf' => $c->csrf, ...$body($i)]);
    }
    parallel($sessions);
    $codes = array_map(static fn(Client $c): int => $c->status, $sessions);
    check("yarışta 500 yok $path", max($codes) < 500, implode(',', $codes));
};
$open = static function (string $who, int $n) use ($env): array {
    $out = [];
    for ($i = 0; $i < $n; $i++) {
        $c = as_user($env, $who, $i);
        $c->csrf = $c->token();
        $out[] = $c;
        $env->resetRates();
    }
    return $out;
};
$sa = $open('usera', 8);
$sb = $open('userb', 8);
$mixed = [];
foreach ($sa as $i => $c) {
    array_push($mixed, $c, $sb[$i]);
}
$tr = $env->trip(1, '+7 days');
$sold = static fn(int $trip): int => (int)$env->one("SELECT COUNT(*) FROM tickets WHERE trip_id=? AND status='purchased'", [$trip]);
$env->setCredit('usera', 100000);
$env->setCredit('userb', 100000);
$race($mixed, static fn(int $i): array => ['trip_id' => $tr, 'seat_no' => 1, 'price' => 10000], '/pages/bilet_al.php');
check('aynı koltuk tek kişiye satılır', $sold($tr) === 1 && $env->credit('usera') + $env->credit('userb') === 190000, $sold($tr) . ' satıldı');

$env->setCredit('usera', 15000);
$tr2 = $env->trip(1, '+7 days');
$race($sa, static fn(int $i): array => ['trip_id' => $tr2, 'seat_no' => $i + 1, 'price' => 10000], '/pages/bilet_al.php');
check('paralel alım bakiyeyi aşmaz', $sold($tr2) === 1 && $env->credit('usera') === 5000, $sold($tr2) . ' bilet, bakiye ' . $env->credit('usera'));

$env->setCredit('usera', 100000);
$env->setCredit('userb', 100000);
$cid = $env->coupon(null, 'YARIS1', 50, null, 1);
$tr3 = $env->trip(1, '+7 days');
$race($mixed, static fn(int $i): array => ['trip_id' => $tr3, 'seat_no' => $i + 1, 'price' => 10000, 'coupon' => 'YARIS1'], '/pages/bilet_al.php');
check('tek kullanımlık kupon bir kez', $sold($tr3) === 1 && (int)$env->one('SELECT used_count FROM coupons WHERE id=?', [$cid]) === 1, $sold($tr3) . ' bilet');

$env->resetRates();
$env->setCredit('usera', 100000);
check('iade yarışı bileti', $buy($sa[0], $tr3, 39));
$rk = (int)$env->one('SELECT MAX(id) FROM tickets');
$race($sa, static fn(int $i): array => ['ticket_id' => $rk], '/pages/bilet_iptal.php');
check('paralel iptal bir kez iade eder', $env->credit('usera') === 100000, (string)$env->credit('usera'));

$env->setCredit('usera', 100000);
$tr4 = $env->trip(1, '+7 days'); // içinde başka bilet olmayan sefer
check('çift iade bileti', $buy($sa[0], $tr4, 38));
$rk = (int)$env->one('SELECT MAX(id) FROM tickets');
$fs = $open('firma', 4);
foreach ($sa as $c) {
    $c->prepare('POST', '/pages/bilet_iptal.php', ['csrf' => $c->csrf, 'ticket_id' => $rk]);
}
foreach ($fs as $c) {
    $c->prepare('POST', '/pages/sefer_iptal.php', ['csrf' => $c->csrf, 'id' => $tr4]);
}
parallel([...$sa, ...$fs]);
check('yolcu iptali + sefer iptali tek iade', $env->credit('usera') === 100000
    && (int)$env->one("SELECT COUNT(*) FROM wallet_tx WHERE ref_ticket_id=? AND type='refund'", [$rk]) === 1,(string)$env->credit('usera'));
check('eksi bakiye yok', (int)$env->one('SELECT COUNT(*) FROM users WHERE credit_cents<0') === 0);
check('çift satılmış koltuk yok', (int)$env->one("SELECT COUNT(*) FROM (SELECT 1 FROM tickets WHERE status='purchased' GROUP BY trip_id, seat_no HAVING COUNT(*)>1)") === 0);

$r = [];
for ($i = 0; $i < 8; $i++) {
    $c = new Client($i);
    $tok = $c->token();
    $c->prepare('POST', '/pages/register.php', ['csrf' => $tok, 'name' => 'Yarış Kayıt', 'email' => 'yaris@bilet.test', 'password' => $env->password, 'password2' => $env->password]);
    $r[] = $c;
}
$env->resetRates();
parallel($r);
check('aynı e-posta bir kez kaydolur, 500 yok', (int)$env->one("SELECT COUNT(*) FROM users WHERE email='yaris@bilet.test'") === 1
    && array_filter($r, static fn(Client $c): bool => $c->status >= 500) === []);
check('karşılama bakiyesi tek kayıt', (int)$env->one("SELECT COUNT(*) FROM wallet_tx WHERE user_id=? AND type='topup'", [$env->uid('yaris')]) === 1);
$codes = [];
for ($i = 0; $i < 14; $i++) {
    $c = new Client($i);
    $codes[] = $c->post('/pages/register.php', ['name' => 'Seri Kayıt', 'email' => "seri$i@bilet.test", 'password' => $env->password, 'password2' => $env->password]);
}
check('seri kayıt sınırlanır', (int)$env->one("SELECT COUNT(*) FROM users WHERE email LIKE 'seri%@bilet.test'") <= 10);
$env->resetRates();
