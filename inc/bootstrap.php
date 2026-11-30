<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

error_reporting(E_ALL);
ini_set('display_errors', APP_ENV === 'dev' ? '1' : '0');
ini_set('log_errors', '1');
date_default_timezone_set('Europe/Istanbul');
mb_internal_encoding('UTF-8');

$scriptDir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
if (str_ends_with($scriptDir, '/pages')) {
    $scriptDir = substr($scriptDir, 0, -6);
}
define('BASE_URL', $scriptDir);
define('PAGES_URL', BASE_URL . '/pages');

foreach (['helpers', 'security', 'db_setup', 'db_connect', 'i18n', 'auth', 'icons', 'layout',
          'trips', 'search_view', 'coupons', 'tickets', 'trip_admin', 'account'] as $module) {
    require_once __DIR__ . '/' . $module . '.php';
}

set_error_handler(static function (int $no, string $msg, string $file, int $line): bool {
    if (!(error_reporting() & $no)) {
        return false;
    }
    throw new ErrorException($msg, 0, $no, $file, $line);
});
set_exception_handler(static function (Throwable $ex): void {
    error_log('Unhandled ' . $ex::class . ': ' . $ex->getMessage() . ' @ ' . $ex->getFile() . ':' . $ex->getLine());
    sec_log('unhandled_error', ['type' => $ex::class]);
    render_plain_error();
});

ob_start();
send_security_headers();
start_secure_session();
init_lang();
