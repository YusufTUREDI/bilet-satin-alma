<?php
declare(strict_types=1);

/** Kuponu doğrular; geçersizse DomainError. Kod denemesi sızdırmasın diye ret sebebi tektir. */
function find_coupon(PDO $pdo, string $code, int $firmId): array
{
    $today = date('Y-m-d');
    $st = $pdo->prepare('SELECT id, discount_percent, discount_cents FROM coupons
                         WHERE code=? AND is_active=1 AND (firm_id IS NULL OR firm_id=?)
                           AND (valid_from IS NULL OR valid_from<=?) AND (valid_until IS NULL OR valid_until>=?)
                           AND (max_uses IS NULL OR used_count<max_uses)
                         ORDER BY firm_id IS NULL LIMIT 1');
    $st->execute([$code, $firmId, $today, $today]);
    $c = $st->fetch();
    if (!$c) {
        throw new DomainError('err.coupon_invalid');
    }
    return $c;
}

function apply_coupon(int $price, array $c): int
{
    $off = 0;
    if ($c['discount_percent'] !== null) {
        $off += intdiv($price * (int)$c['discount_percent'] + 50, 100);
    }
    if ($c['discount_cents'] !== null) {
        $off += (int)$c['discount_cents'];
    }
    return max(0, $price - $off);
}

/** Limiti aynı UPDATE içinde denetler. */
function consume_coupon(PDO $pdo, int $id): void
{
    $st = $pdo->prepare('UPDATE coupons SET used_count=used_count+1
                         WHERE id=? AND is_active=1 AND (max_uses IS NULL OR used_count<max_uses)');
    $st->execute([$id]);
    if ($st->rowCount() !== 1) {
        throw new DomainError('err.coupon_invalid');
    }
}

function release_coupon(PDO $pdo, ?int $id): void
{
    if ($id !== null) {
        $pdo->prepare('UPDATE coupons SET used_count=MAX(0, used_count-1) WHERE id=?')->execute([$id]);
    }
}

/**
 * Kupon formunu doğrular.
 *
 * @return array{0:list<string>,1:array} [hata anahtarları, alanlar]
 */
function validate_coupon(array $src): array
{
    $code = strtoupper(input_str($src, 'code', 40));
    $pct = input_str($src, 'discount_percent', 10);
    $amt = input_str($src, 'discount_amount', 20);
    $max = input_str($src, 'max_uses', 10);
    $from = input_str($src, 'valid_from', 10);
    $until = input_str($src, 'valid_until', 10);
    $percent = $pct === '' ? null : input_int($src, 'discount_percent', -1);
    $cents = $amt === '' ? null : parse_money($amt);
    $maxUses = $max === '' ? null : input_int($src, 'max_uses', 0);

    $bad = array_keys(array_filter([
        'err.coupon_code'    => !preg_match('/^[A-Z0-9_-]{3,32}$/D', $code),
        'err.coupon_empty'   => $pct === '' && $amt === '',
        'err.coupon_percent' => $percent !== null && ($percent < 1 || $percent > 100),
        'err.coupon_amount'  => $amt !== '' && ($cents === null || $cents < 1),
        'err.coupon_max'     => $maxUses !== null && $maxUses < 1,
        'err.date'           => ($from !== '' && !parse_date($from)) || ($until !== '' && !parse_date($until)),
        'err.coupon_range'   => $from !== '' && $until !== '' && $until < $from,
    ]));
    return [$bad, [
        'code' => $code, 'percent' => $percent, 'cents' => $cents, 'max_uses' => $maxUses,
        'from' => $from ?: null, 'until' => $until ?: null,
        'active' => input_str($src, 'is_active', 1) === '0' ? 0 : 1,
    ]];
}

function create_coupon(PDO $pdo, ?int $firmId, array $f): void
{
    tx($pdo, static function (PDO $db) use ($firmId, $f): void {
        if ($firmId !== null) {
            $st = $db->prepare('SELECT 1 FROM firms WHERE id=?');
            $st->execute([$firmId]);
            if ($st->fetchColumn() === false) {
                throw new DomainError('err.firm_missing');
            }
        }
        $st = $db->prepare('SELECT 1 FROM coupons WHERE code=?');
        $st->execute([$f['code']]);
        if ($st->fetchColumn() !== false) {
            throw new DomainError('err.coupon_taken');
        }
        $db->prepare('INSERT INTO coupons(firm_id, code, discount_percent, discount_cents, max_uses, valid_from, valid_until, is_active)
                      VALUES(?,?,?,?,?,?,?,?)')
            ->execute([$firmId, $f['code'], $f['percent'], $f['cents'], $f['max_uses'], $f['from'], $f['until'], $f['active']]);
    });
}

/** Yazma yetkisi SQL içinde uygulanır: firma yöneticisi yalnızca kendi kuponuna dokunur. */
function coupon_scope(array $u): array
{
    return $u['role'] === 'admin' ? ['', []] : [' AND firm_id=?', [(int)$u['firm_id']]];
}

function set_coupon_active(PDO $pdo, array $u, int $id, int $active): void
{
    [$sql, $params] = coupon_scope($u);
    $st = $pdo->prepare('UPDATE coupons SET is_active=? WHERE id=?' . $sql);
    $st->execute([$active, $id, ...$params]);
    if ($st->rowCount() !== 1) {
        throw new DomainError('err.not_found');
    }
}

function delete_coupon(PDO $pdo, array $u, int $id): void
{
    [$sql, $params] = coupon_scope($u);
    $st = $pdo->prepare('DELETE FROM coupons WHERE id=?' . $sql);
    $st->execute([$id, ...$params]);
    if ($st->rowCount() !== 1) {
        throw new DomainError('err.not_found');
    }
}
