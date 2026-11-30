<?php
declare(strict_types=1);

/** Oturumdaki kullanıcıyı her istekte veritabanından tazeler. */
function current_user(): ?array
{
    static $cache = [];
    $id = (int)($_SESSION['uid'] ?? 0);
    if ($id <= 0) {
        return null;
    }
    if (array_key_exists($id, $cache)) {
        return $cache[$id];
    }
    $st = db()->prepare('SELECT u.id, u.firm_id, u.name, u.email, u.role, u.credit_cents, u.password_hash,
                                f.name AS firm_name, f.is_active AS firm_active
                         FROM users u LEFT JOIN firms f ON f.id=u.firm_id
                         WHERE u.id=? AND u.is_active=1');
    $st->execute([$id]);
    $u = $st->fetch();
    if (!$u || !hash_equals((string)($_SESSION['pw_fp'] ?? ''), password_fingerprint((string)$u['password_hash']))) {
        unset($_SESSION['uid'], $_SESSION['pw_fp'], $_SESSION['csrf']);
        return $cache[$id] = null;
    }
    return $cache[$id] = [
        'id'           => (int)$u['id'],
        'firm_id'      => $u['firm_id'] === null ? null : (int)$u['firm_id'],
        'firm_name'    => $u['firm_name'],
        'firm_active'  => (int)($u['firm_active'] ?? 0) === 1,
        'name'         => (string)$u['name'],
        'email'        => (string)$u['email'],
        'role'         => (string)$u['role'],
        'credit_cents' => (int)$u['credit_cents'],
    ];
}

/** Şifre değişince diğer oturumlar geçersiz olur. */
function password_fingerprint(string $hash): string
{
    return hash('sha256', 'session|' . $hash);
}

function login_session(int $id, string $hash): void
{
    session_regenerate_id(true);
    $_SESSION['uid'] = $id;
    $_SESSION['pw_fp'] = password_fingerprint($hash);
    $_SESSION['login_at'] = time();
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

function logout_session(): void
{
    $_SESSION = [];
    session_regenerate_id(true);
}

/** @return string ok | bad | blocked */
function attempt_login(PDO $pdo, string $email, string $password): string
{
    $email = mb_strtolower($email);
    $acct = rate_key('login-acct', $email);
    $pair = rate_key('login-pair', $email . '|' . client_ip());
    $ip = rate_key('login-ip', client_ip());
    $ref = substr(hash('sha256', $email), 0, 12);
    if (!rate_take($pdo, [$pair => 5, $acct => 100, $ip => 40], 600)) {
        sec_log('login_blocked', ['acct' => $ref]);
        return 'blocked';
    }
    $st = $pdo->prepare('SELECT id, password_hash, is_active FROM users WHERE lower(email)=? LIMIT 1');
    $st->execute([$email]);
    $u = $st->fetch();
    $hash = $u ? (string)$u['password_hash'] : DUMMY_HASH;
    $valid = password_verify($password, $hash);
    if (!$u || !$valid || (int)$u['is_active'] !== 1) {
        sec_log('login_failed', ['acct' => $ref]);
        return 'bad';
    }
    rate_clear($pdo, [$pair, $acct]);
    login_session((int)$u['id'], $hash);
    sec_log('login_ok', ['uid' => (int)$u['id']]);
    return 'ok';
}

function require_login(): array
{
    $u = current_user();
    if (!$u) {
        $query = (string)($_SERVER['QUERY_STRING'] ?? '');
        $back = $_SERVER['REQUEST_METHOD'] === 'GET' ? $_SERVER['SCRIPT_NAME'] . ($query !== '' ? '?' . $query : '') : '';
        redirect(url('login', $back !== '' ? ['r' => $back] : []));
    }
    return $u;
}

function require_role(string ...$roles): array
{
    $u = require_login();
    if (!in_array($u['role'], $roles, true)) {
        deny('role');
    }
    return $u;
}

/** Firma yöneticisi ve (yazma için) aktif firma şartı. */
function require_firm(bool $mustBeActive = false): array
{
    $u = require_role('firm_admin');
    if (($u['firm_id'] ?? 0) <= 0) {
        deny('no_firm');
    }
    if ($mustBeActive && !$u['firm_active']) {
        deny('firm_inactive', 'err.firm_inactive');
    }
    return $u;
}

function deny(string $reason, string $key = 'err.forbidden'): never
{
    sec_log('access_denied', ['reason' => $reason, 'uid' => (int)($_SESSION['uid'] ?? 0)]);
    render_error(403, $key);
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf']) || !is_string($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_check(): void
{
    $known = $_SESSION['csrf'] ?? '';
    $given = $_POST['csrf'] ?? '';
    if (!is_string($known) || $known === '' || !is_string($given) || !hash_equals($known, $given)) {
        sec_log('csrf_rejected', ['uid' => (int)($_SESSION['uid'] ?? 0)]);
        render_error(400, 'err.csrf');
    }
}

/** POST ise CSRF'i doğrular ve true döner; GET/HEAD dışındaki yöntemleri reddeder. */
function is_post(): bool
{
    $method = (string)($_SERVER['REQUEST_METHOD'] ?? 'GET');
    if ($method === 'POST') {
        csrf_check();
        return true;
    }
    if ($method !== 'GET' && $method !== 'HEAD') {
        header('Allow: GET, HEAD, POST');
        render_error(405, 'err.method');
    }
    return false;
}

function require_post(): void
{
    if (!is_post()) {
        header('Allow: POST');
        render_error(405, 'err.method');
    }
}
