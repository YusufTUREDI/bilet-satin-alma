<?php
declare(strict_types=1);

// Çalıştırma: php tests/security_test.php   (VERBOSE=1 tüm adımları yazar)
require __DIR__ . '/lib.php';

$shipped = hash_file('sha256', ROOT . '/var/bilet.sqlite');
$env = new Env();
register_shutdown_function(static fn() => $env->stop());

$pages = array_map(static fn(string $f): string => basename($f), glob(ROOT . '/public/pages/*.php') ?: []);
$future = $env->trip(1, '+3 days');

require __DIR__ . '/cases_access.php';
require __DIR__ . '/cases_input.php';
require __DIR__ . '/cases_auth.php';
require __DIR__ . '/cases_business.php';
require __DIR__ . '/cases_static.php';

$env->stop();
section('Depodaki veritabanı');
check('var/bilet.sqlite değişmedi', hash_file('sha256', ROOT . '/var/bilet.sqlite') === $shipped);

echo "\n{$GLOBALS['stats']['pass']} geçti, {$GLOBALS['stats']['fail']} başarısız\n";
exit($GLOBALS['stats']['fail'] > 0 ? 1 : 0);
