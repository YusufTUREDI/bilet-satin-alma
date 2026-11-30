<?php
declare(strict_types=1);

/** Ortam değişkeni okur; boşsa varsayılanı döner. */
function env_str(string $key, string $default = ''): string
{
    $v = getenv($key);
    return ($v === false || $v === '') ? $default : $v;
}

define('BASE_PATH', dirname(__DIR__));
define('APP_ENV', env_str('APP_ENV', 'prod'));
define('DB_PATH', env_str('BILET_DB', BASE_PATH . '/var/bilet.sqlite'));
define('LOG_DIR', env_str('BILET_LOG_DIR', BASE_PATH . '/var/log'));

// TLS'i sonlandıran bir proxy arkasında çerezin Secure olması için 1 yapılır.
define('FORCE_HTTPS', env_str('APP_FORCE_HTTPS') === '1');

const LOG_MAX_BYTES            = 5242880;
const SESSION_IDLE_SECONDS     = 1800;
const SESSION_ABSOLUTE_SECONDS = 28800;
const WELCOME_CREDIT_CENTS     = 100000;
const MAX_SEATS                = 40;
const MAX_PRICE_CENTS          = 10000000;
const CANCEL_LIMIT_MINUTES     = 60;
const LOW_SEAT_THRESHOLD       = 5;

// Var olmayan hesaplarda da bcrypt çalışsın diye kullanılan sabit özet (hiçbir hesaba ait değil).
const DUMMY_HASH = '$2y$12$HTvPrJzgKgu96RmoGEPLGOtHSO8m393M4rQmZ9lqx5G60p1ITzD7O';
