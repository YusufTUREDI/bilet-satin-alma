<?php
declare(strict_types=1);

function table_exists(PDO $pdo, string $name): bool
{
    $st = $pdo->prepare("SELECT 1 FROM sqlite_master WHERE type='table' AND name=?");
    $st->execute([$name]);
    return $st->fetchColumn() !== false;
}

function ensure_schema(PDO $pdo): void
{
    if (!table_exists($pdo, 'users')) {
        tx($pdo, static function (PDO $db): void {
            create_core_tables($db);
            seed_admin($db);
        });
    }
    if (!table_exists($pdo, 'rate_events')) {
        $pdo->exec('CREATE TABLE IF NOT EXISTS rate_events (bucket TEXT NOT NULL, at INTEGER NOT NULL)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS ix_rate_events ON rate_events(bucket, at)');
    }
}

function create_core_tables(PDO $pdo): void
{
    $sql = [
        "CREATE TABLE IF NOT EXISTS firms (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL UNIQUE,
            phone TEXT,
            email TEXT,
            is_active INTEGER NOT NULL DEFAULT 1,
            created_at TEXT NOT NULL DEFAULT (datetime('now','localtime'))
        )",
        "CREATE TABLE IF NOT EXISTS users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            firm_id INTEGER,
            name TEXT NOT NULL,
            email TEXT NOT NULL UNIQUE,
            password_hash TEXT NOT NULL,
            role TEXT NOT NULL CHECK (role IN ('admin','firm_admin','user')),
            credit_cents INTEGER NOT NULL DEFAULT 0 CHECK (credit_cents >= 0),
            is_active INTEGER NOT NULL DEFAULT 1,
            created_at TEXT NOT NULL DEFAULT (datetime('now','localtime')),
            FOREIGN KEY (firm_id) REFERENCES firms(id) ON DELETE SET NULL
        )",
        "CREATE TABLE IF NOT EXISTS trips (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            firm_id INTEGER NOT NULL,
            from_city TEXT NOT NULL,
            to_city TEXT NOT NULL,
            depart_at TEXT NOT NULL,
            arrive_at TEXT,
            price_cents INTEGER NOT NULL CHECK (price_cents >= 0),
            seat_count INTEGER NOT NULL CHECK (seat_count > 0),
            status TEXT NOT NULL DEFAULT 'active' CHECK (status IN ('active','cancelled','past')),
            created_at TEXT NOT NULL DEFAULT (datetime('now','localtime')),
            FOREIGN KEY (firm_id) REFERENCES firms(id) ON DELETE CASCADE
        )",
        "CREATE TABLE IF NOT EXISTS coupons (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            firm_id INTEGER,
            code TEXT NOT NULL UNIQUE,
            discount_percent INTEGER CHECK (discount_percent BETWEEN 0 AND 100),
            discount_cents INTEGER CHECK (discount_cents >= 0),
            max_uses INTEGER CHECK (max_uses IS NULL OR max_uses >= 1),
            used_count INTEGER NOT NULL DEFAULT 0,
            valid_from TEXT,
            valid_until TEXT,
            is_active INTEGER NOT NULL DEFAULT 1 CHECK (is_active IN (0,1)),
            created_at TEXT NOT NULL DEFAULT (datetime('now','localtime')),
            FOREIGN KEY (firm_id) REFERENCES firms(id) ON DELETE CASCADE,
            CHECK (discount_percent IS NOT NULL OR discount_cents IS NOT NULL)
        )",
        "CREATE TABLE IF NOT EXISTS tickets (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            trip_id INTEGER NOT NULL,
            seat_no INTEGER NOT NULL,
            price_cents INTEGER NOT NULL CHECK (price_cents >= 0),
            coupon_id INTEGER,
            status TEXT NOT NULL CHECK (status IN ('purchased','cancelled')),
            purchased_at TEXT,
            cancelled_at TEXT,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            FOREIGN KEY (trip_id) REFERENCES trips(id) ON DELETE CASCADE,
            FOREIGN KEY (coupon_id) REFERENCES coupons(id) ON DELETE SET NULL
        )",
        "CREATE UNIQUE INDEX IF NOT EXISTS ux_tickets_trip_seat_active
            ON tickets(trip_id, seat_no) WHERE status='purchased'",
        "CREATE TABLE IF NOT EXISTS wallet_tx (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            type TEXT NOT NULL CHECK (type IN ('topup','purchase','refund','adjust')),
            amount_cents INTEGER NOT NULL,
            ref_ticket_id INTEGER,
            note TEXT,
            created_at TEXT NOT NULL DEFAULT (datetime('now','localtime')),
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            FOREIGN KEY (ref_ticket_id) REFERENCES tickets(id) ON DELETE SET NULL
        )",
    ];
    foreach ($sql as $statement) {
        $pdo->exec($statement);
    }
}

/** Boş kurulumda yönetici yalnızca ADMIN_EMAIL + ADMIN_PASSWORD verilirse açılır. */
function seed_admin(PDO $pdo): void
{
    $email = strtolower(env_str('ADMIN_EMAIL'));
    $password = env_str('ADMIN_PASSWORD');
    if ($email === '' || $password === '') {
        error_log('Empty database created without an admin; set ADMIN_EMAIL and ADMIN_PASSWORD.');
        return;
    }
    $pdo->prepare("INSERT INTO users (name, email, password_hash, role) VALUES ('Site Yöneticisi', ?, ?, 'admin')")
        ->execute([$email, password_hash($password, PASSWORD_DEFAULT)]);
}
