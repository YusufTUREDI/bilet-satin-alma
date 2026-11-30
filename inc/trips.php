<?php
declare(strict_types=1);

const TIME_SLOTS = ['morning' => [6, 12], 'noon' => [12, 18], 'evening' => [18, 24], 'night' => [0, 6]];
const SORTS = ['best', 'cheap', 'early'];
const RESULT_LIMIT = 60;

/** Satışa açık: sefer aktif, firma aktif, kalkış gelecekte. */
function open_trips(PDO $pdo, ?DateTimeImmutable $from = null, ?DateTimeImmutable $to = null): array
{
    $sql = "SELECT t.id, t.firm_id, t.from_city, t.to_city, t.depart_at, t.arrive_at, t.price_cents, t.seat_count,
                   f.name AS firm_name,
                   (SELECT COUNT(*) FROM tickets k WHERE k.trip_id=t.id AND k.status='purchased') AS sold
            FROM trips t JOIN firms f ON f.id=t.firm_id
            WHERE t.status='active' AND f.is_active=1 AND t.depart_at > ?";
    $params = [date('Y-m-d H:i')];
    if ($from) {
        $sql .= ' AND t.depart_at >= ?';
        $params[] = $from->format('Y-m-d') . ' 00:00';
    }
    if ($to) {
        $sql .= ' AND t.depart_at <= ?';
        $params[] = $to->format('Y-m-d') . ' 23:59';
    }
    $st = $pdo->prepare($sql . ' ORDER BY t.depart_at, t.id LIMIT 2000');
    $st->execute($params);
    return array_map('trip_view', $st->fetchAll());
}

function trip_view(array $r): array
{
    $dep = to_datetime((string)$r['depart_at']);
    $arr = to_datetime($r['arrive_at']);
    $minutes = ($dep && $arr && $arr > $dep) ? intdiv($arr->getTimestamp() - $dep->getTimestamp(), 60) : null;
    return [
        ...$r,
        'id' => (int)$r['id'],
        'firm_id' => (int)$r['firm_id'],
        'price_cents' => (int)$r['price_cents'],
        'seat_count' => (int)$r['seat_count'],
        'free' => max(0, (int)$r['seat_count'] - (int)$r['sold']),
        'minutes' => $minutes,
        'hour' => $dep ? (int)$dep->format('G') : 0,
        'day' => $dep ? $dep->format('Y-m-d') : '',
    ];
}

function on_route(array $trip, string $from, string $to): bool
{
    return ($from === '' || str_contains(city_key($trip['from_city']), city_key($from)))
        && ($to === '' || str_contains(city_key($trip['to_city']), city_key($to)));
}

function in_slot(int $hour, string $slot): bool
{
    [$a, $b] = TIME_SLOTS[$slot];
    return $hour >= $a && $hour < $b;
}

/** @return list<string> izin verilen değerlerle sınırlanmış çoklu seçim */
function input_list(array $src, string $key, array $allowed): array
{
    $v = $src[$key] ?? [];
    $v = is_array($v) ? array_filter($v, 'is_string') : [];
    return array_values(array_intersect($allowed, $v));
}

function filter_trips(array $trips, array $firmIds, array $slots): array
{
    return array_values(array_filter($trips, static function (array $t) use ($firmIds, $slots): bool {
        $firmOk = !$firmIds || in_array((string)$t['firm_id'], $firmIds, true);
        $slotOk = !$slots || array_filter($slots, static fn(string $s): bool => in_slot($t['hour'], $s));
        return $firmOk && $slotOk;
    }));
}

/** Öneri puanı: fiyat ve sürenin en iyiye oranı; düşük olan iyidir. */
function trip_score(array $t, int $minPrice, int $minMinutes): float
{
    $price = $minPrice > 0 ? $t['price_cents'] / $minPrice : 1.0;
    $time = ($minMinutes > 0 && $t['minutes']) ? $t['minutes'] / $minMinutes : 2.0;
    return $price * 0.6 + $time * 0.4 + ($t['free'] === 0 ? 100 : 0);
}

function sort_trips(array $trips, string $sort): array
{
    if (!$trips) {
        return [];
    }
    $minPrice = min(array_column($trips, 'price_cents'));
    $minutes = array_filter(array_column($trips, 'minutes'));
    $minMinutes = $minutes ? min($minutes) : 0;
    $sorted = $trips;
    usort($sorted, static fn(array $a, array $b): int => match ($sort) {
        'cheap' => [$a['price_cents'], $a['depart_at']] <=> [$b['price_cents'], $b['depart_at']],
        'early' => [$a['depart_at'], $a['id']] <=> [$b['depart_at'], $b['id']],
        default => trip_score($a, $minPrice, $minMinutes) <=> trip_score($b, $minPrice, $minMinutes),
    });
    return $sorted;
}

/** Seçili günün ±3 günü ve her günün en düşük fiyatı. */
function fare_strip(PDO $pdo, DateTimeImmutable $day, string $from, string $to): array
{
    $min = [];
    foreach (open_trips($pdo, $day->modify('-3 days'), $day->modify('+3 days')) as $t) {
        if ($t['free'] > 0 && on_route($t, $from, $to)) {
            $min[$t['day']] = min($min[$t['day']] ?? PHP_INT_MAX, $t['price_cents']);
        }
    }
    return array_map(static function (int $i) use ($day, $min): array {
        $d = $day->modify($i . ' days');
        return ['date' => $d, 'price' => $min[$d->format('Y-m-d')] ?? null, 'selected' => $i === 0,
                'past' => $d->format('Y-m-d') < date('Y-m-d')];
    }, range(-3, 3));
}

/** @return list<array{from:string,to:string,price:int,count:int}> */
function popular_routes(array $trips, int $limit = 6): array
{
    $routes = [];
    foreach ($trips as $t) {
        $key = city_key($t['from_city']) . '|' . city_key($t['to_city']);
        $old = $routes[$key] ?? null;
        $routes[$key] = [
            'from' => city_label($t['from_city']),
            'to' => city_label($t['to_city']),
            'price' => min($old['price'] ?? PHP_INT_MAX, $t['price_cents']),
            'count' => ($old['count'] ?? 0) + 1,
        ];
    }
    usort($routes, static fn(array $a, array $b): int => [$b['count'], $a['price']] <=> [$a['count'], $b['price']]);
    return array_slice($routes, 0, $limit);
}

/** @return list<string> */
function city_options(array $trips): array
{
    $all = [];
    foreach ($trips as $t) {
        foreach ([$t['from_city'], $t['to_city']] as $c) {
            $all[city_key($c)] = city_label($c);
        }
    }
    ksort($all);
    return array_values($all);
}

/** @return array<int,list<int>> sefer => dolu koltuklar */
function taken_seats(PDO $pdo, array $tripIds): array
{
    if (!$tripIds) {
        return [];
    }
    $marks = implode(',', array_fill(0, count($tripIds), '?'));
    $st = $pdo->prepare("SELECT trip_id, seat_no FROM tickets WHERE status='purchased' AND trip_id IN ($marks)");
    $st->execute(array_values($tripIds));
    $out = [];
    foreach ($st->fetchAll() as $r) {
        $out[(int)$r['trip_id']][] = (int)$r['seat_no'];
    }
    return $out;
}
