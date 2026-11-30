<?php
declare(strict_types=1);

/**
 * Test altyapısı. Depodaki veritabanının geçici bir kopyasını kullanır,
 * var/bilet.sqlite dosyasını hiçbir zaman açmaz.
 */
date_default_timezone_set('Europe/Istanbul'); // uygulamayla aynı saat
const ROOT = __DIR__ . '/..';
const BASE_PORT = 8140;
const WORKERS = 4;

$GLOBALS['stats'] = ['pass' => 0, 'fail' => 0];

function section(string $title): void
{
    echo "\n== $title\n";
}

function check(string $name, bool $ok, string $detail = ''): void
{
    $GLOBALS['stats'][$ok ? 'pass' : 'fail']++;
    if (!$ok) {
        echo "  FAIL  $name" . ($detail !== '' ? " :: $detail" : '') . "\n";
    } elseif (getenv('VERBOSE')) {
        echo "  ok    $name\n";
    }
}

final class Env
{
    public string $dir;
    public string $dbFile;
    public string $password;
    private array $procs = [];

    public function __construct()
    {
        $this->dir = sys_get_temp_dir() . '/bilet-test-' . bin2hex(random_bytes(5));
        mkdir($this->dir . '/sess', 0700, true);
        $this->dbFile = $this->dir . '/test.sqlite';
        copy(ROOT . '/var/bilet.sqlite', $this->dbFile);
        $this->password = 'Tst-' . bin2hex(random_bytes(8));
        $this->fixtures();
        for ($i = 0; $i < WORKERS; $i++) {
            $this->procs[] = $this->serve(BASE_PORT + $i, $this->dbFile);
        }
        usleep(1500000);
    }

    /** @return resource */
    public function serve(int $port, string $db)
    {
        $cmd = [PHP_BINARY, '-d', 'session.save_path=' . $this->dir . '/sess', '-S', "127.0.0.1:$port", '-t', realpath(ROOT . '/public')];
        $env = [...getenv(), 'BILET_DB' => $db, 'BILET_LOG_DIR' => $this->dir . '/log', 'APP_ENV' => 'prod'];
        $log = ['file', $this->dir . "/server-$port.log", 'a'];
        $p = proc_open($cmd, [0 => ['pipe', 'r'], 1 => $log, 2 => $log], $pipes, null, $env);
        if (!is_resource($p)) {
            throw new RuntimeException('Test server could not start.');
        }
        return $p;
    }

    public function db(): PDO
    {
        $pdo = new PDO('sqlite:' . $this->dbFile, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
        $pdo->exec('PRAGMA busy_timeout = 5000');
        return $pdo;
    }

    public function one(string $sql, array $params = []): mixed
    {
        $st = $this->db()->prepare($sql);
        $st->execute($params);
        return $st->fetchColumn();
    }

    public function run(string $sql, array $params = []): void
    {
        $this->db()->prepare($sql)->execute($params);
    }

    public function resetRates(): void
    {
        $this->db()->exec('DELETE FROM rate_events');
    }

    public function log(): string
    {
        $f = $this->dir . '/log/security.log';
        return is_file($f) ? (string)file_get_contents($f) : '';
    }

    public function trip(int $firm, string $when, int $price = 10000, int $seats = 40): int
    {
        $pdo = $this->db();
        $pdo->prepare("INSERT INTO trips(firm_id, from_city, to_city, depart_at, arrive_at, price_cents, seat_count, status)
                       VALUES(?, 'Testkent', 'Deneme', ?, NULL, ?, ?, 'active')")
            ->execute([$firm, date('Y-m-d H:i', strtotime($when)), $price, $seats]);
        return (int)$pdo->lastInsertId();
    }

    public function coupon(?int $firm, string $code, ?int $percent, ?int $cents, ?int $max = null): int
    {
        $pdo = $this->db();
        $pdo->prepare('INSERT INTO coupons(firm_id, code, discount_percent, discount_cents, max_uses, is_active) VALUES(?,?,?,?,?,1)')
            ->execute([$firm, $code, $percent, $cents, $max]);
        return (int)$pdo->lastInsertId();
    }

    public function uid(string $who): int
    {
        return (int)$this->one('SELECT id FROM users WHERE email=?', ["$who@bilet.test"]);
    }

    public function credit(string $who): int
    {
        return (int)$this->one('SELECT credit_cents FROM users WHERE email=?', ["$who@bilet.test"]);
    }

    public function setCredit(string $who, int $cents): void
    {
        $this->run('UPDATE users SET credit_cents=? WHERE email=?', [$cents, "$who@bilet.test"]);
    }

    private function fixtures(): void
    {
        $pdo = $this->db();
        $pdo->exec('CREATE TABLE IF NOT EXISTS rate_events (bucket TEXT NOT NULL, at INTEGER NOT NULL)');
        $pdo->exec("INSERT INTO firms(name, is_active) VALUES('Pasif Test Firma', 0)");
        $inactive = (int)$pdo->lastInsertId();
        $hash = password_hash($this->password, PASSWORD_BCRYPT, ['cost' => 4]);
        $st = $pdo->prepare("INSERT INTO users(firm_id, name, email, password_hash, role, credit_cents) VALUES(?,?,?,?,?,?)");
        foreach ([['usera', 'user', null], ['userb', 'user', null], ['userc', 'user', null], ['firma', 'firm_admin', 1],
                  ['firmb', 'firm_admin', 2], ['firmx', 'firm_admin', $inactive], ['nofirm', 'firm_admin', null],
                  ['root', 'admin', null]] as [$n, $role, $firm]) {
            $st->execute([$firm, "Test $n", "$n@bilet.test", $hash, $role, 100000]);
        }
    }

    public function stop(): void
    {
        foreach ($this->procs as $p) {
            proc_terminate($p);
            proc_close($p);
        }
        $this->procs = [];
    }
}

final class Client
{
    public CurlHandle $ch;
    public int $status = 0;
    public string $body = '';
    public array $headers = [];
    public string $base;
    public string $csrf = '';

    public function __construct(int $worker = 0)
    {
        $this->base = 'http://127.0.0.1:' . (BASE_PORT + $worker % WORKERS);
        $this->ch = curl_init();
        curl_setopt_array($this->ch, [CURLOPT_COOKIEFILE => '', CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30,
            CURLOPT_HEADERFUNCTION => function ($ch, string $line): int {
                if (str_contains($line, ':')) {
                    [$k, $v] = explode(':', $line, 2);
                    $this->headers[strtolower(trim($k))][] = trim($v);
                }
                return strlen($line);
            }]);
    }

    public function prepare(string $method, string $path, array|string|null $data = null): void
    {
        $this->headers = [];
        curl_setopt_array($this->ch, [CURLOPT_URL => $this->base . $path, CURLOPT_HTTPGET => true, CURLOPT_NOBODY => $method === 'HEAD']);
        if ($data !== null) {
            curl_setopt($this->ch, CURLOPT_POSTFIELDS, is_array($data) ? http_build_query($data) : $data);
        }
        curl_setopt($this->ch, CURLOPT_CUSTOMREQUEST, $method);
    }

    public function req(string $method, string $path, array|string|null $data = null): int
    {
        $this->prepare($method, $path, $data);
        $this->body = (string)curl_exec($this->ch);
        return $this->status = (int)curl_getinfo($this->ch, CURLINFO_RESPONSE_CODE);
    }

    public function get(string $path): int
    {
        return $this->req('GET', $path);
    }

    /** CSRF alanını ekleyerek gönderir. */
    public function post(string $path, array $data = []): int
    {
        return $this->req('POST', $path, ['csrf' => $this->token(), ...$data]);
    }

    public function token(): string
    {
        $this->get('/pages/login.php');
        if ($this->status !== 200) {
            $this->get('/pages/404.php');
        }
        return preg_match('/name="csrf" value="([a-f0-9]{64})"/', $this->body, $m) ? $m[1] : '';
    }

    public function login(string $email, string $password, array $extra = []): int
    {
        return $this->post('/pages/login.php', ['email' => $email, 'password' => $password, ...$extra]);
    }

    public function location(): string
    {
        return $this->headers['location'][0] ?? '';
    }

    public function sid(): string
    {
        foreach ((array)curl_getinfo($this->ch, CURLINFO_COOKIELIST) as $row) {
            $f = explode("\t", $row);
            if (($f[5] ?? '') === 'bilet_sid') {
                return $f[6];
            }
        }
        return '';
    }
}

function as_user(Env $env, string $who, int $worker = 0): Client
{
    $c = new Client($worker);
    $c->login("$who@bilet.test", $env->password);
    if ($c->status !== 303) {
        throw new RuntimeException("Fixture login failed for $who: {$c->status}");
    }
    return $c;
}

/** Hazırlanmış istekleri aynı anda gönderir. */
function parallel(array $clients): void
{
    $mh = curl_multi_init();
    foreach ($clients as $c) {
        curl_multi_add_handle($mh, $c->ch);
    }
    do {
        curl_multi_exec($mh, $running);
        curl_multi_select($mh, 0.2);
    } while ($running > 0);
    foreach ($clients as $c) {
        $c->status = (int)curl_getinfo($c->ch, CURLINFO_RESPONSE_CODE);
        $c->body = (string)curl_multi_getcontent($c->ch);
        curl_multi_remove_handle($mh, $c->ch);
    }
}
