<?php
declare(strict_types=1);

/**
 * Yeni yolcu hesabı açar.
 *
 * @return list<string> hata anahtarları; boşsa kayıt tamamdır
 */
function register_user(PDO $pdo, array $src): array
{
    $name = input_str($src, 'name', 81);
    $email = mb_strtolower(input_str($src, 'email', 201));
    $password = input_password($src, 'password');
    $bad = array_keys(array_filter([
        'err.name'           => mb_strlen($name) < 2 || mb_strlen($name) > 80,
        'err.email'          => !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 200,
        'err.password_match' => $password !== input_password($src, 'password2'),
    ]));
    $bad = [...$bad, ...password_errors($password, $email)];
    if ($bad) {
        return $bad;
    }
    if (!rate_take($pdo, [rate_key('register-ip', client_ip()) => 10], 3600)) {
        sec_log('register_blocked');
        return ['err.too_many'];
    }
    $hash = password_hash($password, PASSWORD_DEFAULT);
    return tx($pdo, static function (PDO $db) use ($name, $email, $hash): array {
        $st = $db->prepare('SELECT 1 FROM users WHERE lower(email)=?');
        $st->execute([$email]);
        if ($st->fetchColumn() !== false) {
            return ['err.email_taken'];
        }
        $db->prepare("INSERT INTO users(firm_id, name, email, password_hash, role, credit_cents, is_active)
                      VALUES(NULL, ?, ?, ?, 'user', ?, 1)")
            ->execute([$name, $email, $hash, WELCOME_CREDIT_CENTS]);
        $id = (int)$db->lastInsertId();
        wallet_entry($db, $id, 'topup', WELCOME_CREDIT_CENTS, null, 'Hoş geldin bakiyesi');
        sec_log('register_ok', ['uid' => $id]);
        return [];
    });
}

/**
 * Ad ve isteğe bağlı şifre değişikliği.
 *
 * @return list<string> hata anahtarları
 */
function update_profile(PDO $pdo, array $u, array $src): array
{
    $name = input_str($src, 'name', 81);
    $cur = input_password($src, 'curpass');
    $new = input_password($src, 'newpass');
    $again = input_password($src, 'newpass2');
    $bad = mb_strlen($name) < 2 || mb_strlen($name) > 80 ? ['err.name'] : [];
    $changing = $cur !== '' || $new !== '' || $again !== '';
    if ($changing) {
        $bad = [...$bad, ...password_errors($new, $u['email'])];
        if ($new !== $again) {
            $bad[] = 'err.password_match';
        }
        if (!$bad) {
            $bad = verify_current_password($pdo, $u['id'], $cur);
        }
    }
    if ($bad) {
        return $bad;
    }
    $pdo->prepare('UPDATE users SET name=? WHERE id=?')->execute([$name, $u['id']]);
    if ($changing) {
        $hash = password_hash($new, PASSWORD_DEFAULT);
        $pdo->prepare('UPDATE users SET password_hash=? WHERE id=?')->execute([$hash, $u['id']]);
        login_session($u['id'], $hash);
        sec_log('password_changed', ['uid' => $u['id']]);
    }
    return [];
}

/** @return list<string> */
function verify_current_password(PDO $pdo, int $userId, string $password): array
{
    $key = rate_key('curpass', (string)$userId);
    if (!rate_take($pdo, [$key => 5], 600)) {
        sec_log('curpass_blocked', ['uid' => $userId]);
        return ['err.too_many'];
    }
    $st = $pdo->prepare('SELECT password_hash FROM users WHERE id=?');
    $st->execute([$userId]);
    if (!password_verify($password, (string)$st->fetchColumn())) {
        return ['err.password_current'];
    }
    rate_clear($pdo, [$key]);
    return [];
}

/** Bir firmanın tek yöneticisi olur; önce mevcut yöneticinin yetkisi geri alınmalıdır. */
function promote_firm_admin(PDO $pdo, int $userId, int $firmId): void
{
    tx($pdo, static function (PDO $db) use ($userId, $firmId): void {
        $st = $db->prepare("SELECT 1 FROM users WHERE role='firm_admin' AND firm_id=? LIMIT 1");
        $st->execute([$firmId]);
        if ($st->fetchColumn() !== false) {
            throw new DomainError('err.firm_has_admin');
        }
        $st = $db->prepare("UPDATE users SET role='firm_admin', firm_id=?
                            WHERE id=? AND role='user' AND is_active=1
                              AND EXISTS(SELECT 1 FROM firms WHERE id=? AND is_active=1)");
        $st->execute([$firmId, $userId, $firmId]);
        if ($st->rowCount() !== 1) {
            throw new DomainError('err.promote');
        }
    });
    sec_log('role_promoted', ['target' => $userId, 'firm' => $firmId, 'uid' => (int)($_SESSION['uid'] ?? 0)]);
}

function demote_firm_admin(PDO $pdo, int $userId): void
{
    $st = $pdo->prepare("UPDATE users SET role='user', firm_id=NULL WHERE id=? AND role='firm_admin'");
    $st->execute([$userId]);
    if ($st->rowCount() !== 1) {
        throw new DomainError('err.demote');
    }
    sec_log('role_demoted', ['target' => $userId, 'uid' => (int)($_SESSION['uid'] ?? 0)]);
}

/** @return list<string> hata anahtarları */
function create_firm(PDO $pdo, array $src): array
{
    $name = input_str($src, 'name', 121);
    $phone = input_str($src, 'phone', 31);
    $email = mb_strtolower(input_str($src, 'email', 201));
    $bad = array_keys(array_filter([
        'err.firm_name'  => mb_strlen($name) < 2 || mb_strlen($name) > 120,
        'err.phone'      => $phone !== '' && !preg_match('/^[0-9 +()-]{5,30}$/D', $phone),
        'err.email'      => $email !== '' && (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 200),
    ]));
    if ($bad) {
        return $bad;
    }
    return tx($pdo, static function (PDO $db) use ($name, $phone, $email, $src): array {
        $st = $db->prepare('SELECT 1 FROM firms WHERE name=?');
        $st->execute([$name]);
        if ($st->fetchColumn() !== false) {
            return ['err.firm_taken'];
        }
        $db->prepare('INSERT INTO firms(name, phone, email, is_active) VALUES(?,?,?,?)')
            ->execute([$name, $phone, $email, input_str($src, 'is_active', 1) === '0' ? 0 : 1]);
        return [];
    });
}

function set_firm_active(PDO $pdo, int $id, int $active): void
{
    $st = $pdo->prepare('UPDATE firms SET is_active=? WHERE id=?');
    $st->execute([$active, $id]);
    if ($st->rowCount() !== 1) {
        throw new DomainError('err.not_found');
    }
    sec_log('firm_status', ['firm' => $id, 'active' => $active, 'uid' => (int)($_SESSION['uid'] ?? 0)]);
}
