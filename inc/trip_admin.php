<?php
declare(strict_types=1);

/**
 * Sefer formunu doğrular (ekleme ve düzenleme ortak).
 *
 * @return array{0:list<string>,1:array} [hata anahtarları, alanlar]
 */
function validate_trip(array $src): array
{
    $from = input_str($src, 'from_city', 81);
    $to = input_str($src, 'to_city', 81);
    $dep = parse_datetime(input_str($src, 'depart_at', 16));
    $arrRaw = input_str($src, 'arrive_at', 16);
    $arr = $arrRaw === '' ? null : parse_datetime($arrRaw);
    $price = parse_money(input_str($src, 'price', 20));
    $seats = input_int($src, 'seat_count');
    $cityOk = static fn(string $c): bool => (bool)preg_match("/^[\p{L}\p{M}][\p{L}\p{M} .'()-]{1,79}$/uD", $c);

    $bad = array_keys(array_filter([
        'err.from_city'   => !$cityOk($from),
        'err.to_city'     => !$cityOk($to),
        'err.same_city'   => $from !== '' && city_key($from) === city_key($to),
        'err.depart'      => !$dep,
        'err.depart_past' => $dep && $dep <= new DateTimeImmutable('now'),
        'err.arrive'      => $arrRaw !== '' && !$arr,
        'err.arrive_order' => $dep && $arr && $arr <= $dep,
        'err.price'       => $price === null || $price < 1,
        'err.seats'       => $seats < 1 || $seats > MAX_SEATS,
    ]));
    return [$bad, [
        'from' => $from, 'to' => $to, 'depart' => $dep?->format('Y-m-d H:i'),
        'arrive' => $arr?->format('Y-m-d H:i'), 'price' => $price, 'seats' => $seats,
    ]];
}

function create_trip(PDO $pdo, int $firmId, array $f): int
{
    $pdo->prepare("INSERT INTO trips(firm_id, from_city, to_city, depart_at, arrive_at, price_cents, seat_count, status)
                   VALUES(?,?,?,?,?,?,?,'active')")
        ->execute([$firmId, $f['from'], $f['to'], $f['depart'], $f['arrive'], $f['price'], $f['seats']]);
    return (int)$pdo->lastInsertId();
}

function firm_trip(PDO $pdo, int $firmId, int $id): ?array
{
    $st = $pdo->prepare("SELECT t.*, (SELECT COUNT(*) FROM tickets k WHERE k.trip_id=t.id AND k.status='purchased') AS sold
                         FROM trips t WHERE t.id=? AND t.firm_id=?");
    $st->execute([$id, $firmId]);
    return $st->fetch() ?: null;
}

/** Düzenlenebilir/iptal edilebilir: aktif ve henüz kalkmamış. */
function trip_is_open(array $trip): bool
{
    return $trip['status'] === 'active' && (string)$trip['depart_at'] > date('Y-m-d H:i');
}

/** Bilet satıldıysa güzergâh ve saat değişmez, koltuk sayısı satılan en yüksek numaranın altına inmez. */
function update_trip(PDO $pdo, int $firmId, int $id, array $f): void
{
    tx($pdo, static function (PDO $db) use ($firmId, $id, $f): void {
        $trip = firm_trip($db, $firmId, $id);
        if (!$trip) {
            throw new DomainError('err.not_found');
        }
        if (!trip_is_open($trip)) {
            throw new DomainError('err.trip_closed');
        }
        if ((int)$trip['sold'] > 0) {
            $same = $f['from'] === $trip['from_city'] && $f['to'] === $trip['to_city']
                && $f['depart'] === $trip['depart_at'] && $f['arrive'] === $trip['arrive_at'];
            if (!$same) {
                throw new DomainError('err.trip_sold');
            }
            $st = $db->prepare("SELECT MAX(seat_no) FROM tickets WHERE trip_id=? AND status='purchased'");
            $st->execute([$id]);
            if ($f['seats'] < (int)$st->fetchColumn()) {
                throw new DomainError('err.seats_sold');
            }
        }
        $db->prepare('UPDATE trips SET from_city=?, to_city=?, depart_at=?, arrive_at=?, price_cents=?, seat_count=?
                      WHERE id=? AND firm_id=?')
            ->execute([$f['from'], $f['to'], $f['depart'], $f['arrive'], $f['price'], $f['seats'], $id, $firmId]);
    });
}

/** Seferi iptal eder ve satılmış tüm biletleri iade eder. */
function cancel_trip(PDO $pdo, int $firmId, int $id): int
{
    return tx($pdo, static function (PDO $db) use ($firmId, $id): int {
        $trip = firm_trip($db, $firmId, $id);
        if (!$trip) {
            throw new DomainError('err.not_found');
        }
        if (!trip_is_open($trip)) {
            throw new DomainError('err.trip_closed');
        }
        $db->prepare("UPDATE trips SET status='cancelled' WHERE id=? AND firm_id=?")->execute([$id, $firmId]);
        $st = $db->prepare("SELECT id, user_id, price_cents, coupon_id FROM tickets WHERE trip_id=? AND status='purchased'");
        $st->execute([$id]);
        $tickets = $st->fetchAll();
        foreach ($tickets as $k) {
            refund_ticket($db, $k, 'Sefer iptali iadesi');
        }
        return count($tickets);
    });
}
