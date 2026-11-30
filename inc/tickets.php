<?php
declare(strict_types=1);

/** Cüzdan hareketi. */
function wallet_entry(PDO $pdo, int $userId, string $type, int $cents, ?int $ticketId, string $note): void
{
    $pdo->prepare('INSERT INTO wallet_tx(user_id, type, amount_cents, ref_ticket_id, note, created_at) VALUES(?,?,?,?,?,?)')
        ->execute([$userId, $type, $cents, $ticketId, $note, now_sql()]);
}

/**
 * Bilet satın alır. Fiyat her zaman veritabanından gelir; $shownPrice yalnızca
 * kullanıcı ekrandayken fiyat değiştiyse işlemi durdurmak içindir.
 */
function purchase_ticket(PDO $pdo, int $userId, int $tripId, int $seat, string $code, int $shownPrice): int
{
    if ($code !== '' && !rate_take($pdo, [rate_key('coupon', (string)$userId) => 15], 600)) {
        throw new DomainError('err.too_many');
    }
    return tx($pdo, static function (PDO $db) use ($userId, $tripId, $seat, $code, $shownPrice): int {
        $trip = sellable_trip($db, $tripId, $seat);
        $price = (int)$trip['price_cents'];
        if ($price !== $shownPrice) {
            throw new DomainError('err.price_changed');
        }
        $couponId = null;
        if ($code !== '') {
            $coupon = find_coupon($db, $code, (int)$trip['firm_id']);
            $price = apply_coupon($price, $coupon);
            $couponId = (int)$coupon['id'];
            consume_coupon($db, $couponId);
        }
        $pay = $db->prepare("UPDATE users SET credit_cents=credit_cents-?
                             WHERE id=? AND is_active=1 AND role='user' AND credit_cents>=?");
        $pay->execute([$price, $userId, $price]);
        if ($pay->rowCount() !== 1) {
            throw new DomainError('err.balance');
        }
        $db->prepare("INSERT INTO tickets(user_id, trip_id, seat_no, price_cents, coupon_id, status, purchased_at)
                      VALUES(?,?,?,?,?,'purchased',?)")
            ->execute([$userId, $tripId, $seat, $price, $couponId, now_sql()]);
        $ticketId = (int)$db->lastInsertId();
        wallet_entry($db, $userId, 'purchase', $price, $ticketId, 'Bilet satın alma');
        return $ticketId;
    });
}

function sellable_trip(PDO $db, int $tripId, int $seat): array
{
    $st = $db->prepare("SELECT t.firm_id, t.depart_at, t.price_cents, t.seat_count
                        FROM trips t JOIN firms f ON f.id=t.firm_id
                        WHERE t.id=? AND t.status='active' AND f.is_active=1");
    $st->execute([$tripId]);
    $trip = $st->fetch();
    if (!$trip) {
        throw new DomainError('err.trip_closed');
    }
    if ((string)$trip['depart_at'] <= date('Y-m-d H:i')) {
        throw new DomainError('err.trip_departed');
    }
    if ($seat < 1 || $seat > (int)$trip['seat_count']) {
        throw new DomainError('err.seat_invalid');
    }
    $st = $db->prepare("SELECT 1 FROM tickets WHERE trip_id=? AND seat_no=? AND status='purchased'");
    $st->execute([$tripId, $seat]);
    if ($st->fetchColumn() !== false) {
        throw new DomainError('err.seat_taken');
    }
    return $trip;
}

function cancellable(string $status, string $departAt): bool
{
    $limit = date('Y-m-d H:i', time() + CANCEL_LIMIT_MINUTES * 60);
    return $status === 'purchased' && $departAt > $limit;
}

/** Yolcunun kendi biletini iptal etmesi. */
function cancel_ticket(PDO $pdo, int $userId, int $ticketId): int
{
    return tx($pdo, static function (PDO $db) use ($userId, $ticketId): int {
        $st = $db->prepare('SELECT k.id, k.user_id, k.price_cents, k.coupon_id, k.status, t.depart_at
                            FROM tickets k JOIN trips t ON t.id=k.trip_id WHERE k.id=? AND k.user_id=?');
        $st->execute([$ticketId, $userId]);
        $k = $st->fetch();
        if (!$k) {
            throw new DomainError('err.ticket_missing');
        }
        if (!cancellable((string)$k['status'], (string)$k['depart_at'])) {
            throw new DomainError('err.cancel_late');
        }
        refund_ticket($db, $k, 'Bilet iptali iadesi');
        return (int)$k['price_cents'];
    });
}

/** İade tek bir koşullu UPDATE'e bağlıdır; ikinci kez çalışmaz. Transaction içinde çağrılır. */
function refund_ticket(PDO $db, array $k, string $note): void
{
    $st = $db->prepare("UPDATE tickets SET status='cancelled', cancelled_at=?, seat_no=-ABS(seat_no)
                        WHERE id=? AND status='purchased'");
    $st->execute([now_sql(), (int)$k['id']]);
    if ($st->rowCount() !== 1) {
        throw new DomainError('err.ticket_missing');
    }
    $db->prepare('UPDATE users SET credit_cents=credit_cents+? WHERE id=?')
        ->execute([(int)$k['price_cents'], (int)$k['user_id']]);
    release_coupon($db, $k['coupon_id'] === null ? null : (int)$k['coupon_id']);
    wallet_entry($db, (int)$k['user_id'], 'refund', (int)$k['price_cents'], (int)$k['id'], $note);
}
