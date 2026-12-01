<?php
declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

/* ---------- environment ---------- */
function env(string $key, ?string $default = null): ?string
{
    static $file = null;
    if ($file === null) {
        $file = [];
        $path = __DIR__ . '/../.env';
        if (is_readable($path)) {
            foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
                if ($line[0] === '#' || !str_contains($line, '=')) continue;
                [$k, $v] = explode('=', $line, 2);
                $file[trim($k)] = trim($v);
            }
        }
    }
    $val = getenv($key);
    if ($val !== false) return $val;
    return $file[$key] ?? $default;
}

/* ---------- http helpers ---------- */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function json_out(int $status, array $data): never
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function fail(int $status, string $message): never
{
    json_out($status, ['success' => false, 'message' => $message]);
}

function require_method(string ...$methods): void
{
    if (!in_array($_SERVER['REQUEST_METHOD'], $methods, true)) {
        fail(405, 'Method not allowed.');
    }
}

set_exception_handler(function (Throwable $e) {
    error_log($e->getMessage());
    fail(500, 'Something went wrong on our side. Please try again.');
});

/* ---------- input cleaning ---------- */
function clean(?string $v, int $max = 255): string
{
    $v = trim((string)$v);
    $v = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $v) ?? '';
    return mb_substr($v, 0, $max);
}

function clean_text(?string $v, int $max): string
{
    return clean(strip_tags((string)$v), $max);
}

/* ---------- validation ---------- */
function validate_password(string $password, string $username = ''): ?string
{
    if (strlen($password) < 8 || strlen($password) > 72) {
        return 'Password must be between 8 and 72 characters.';
    }
    if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
        return 'Password must include at least one letter and one number.';
    }
    if ($username !== '' && stripos($password, $username) !== false) {
        return 'Password must not contain your username.';
    }
    return null;
}

function calc_age(string $dob): int
{
    return (new DateTime($dob))->diff(new DateTime('today'))->y;
}

/** Validates and cleans the profile fields, or ends the request with a 422. Age is always calculated from the date of birth. */
function parse_profile(array $in, bool $required): array
{
    $name    = clean_text($in['name'] ?? '', 80);
    $dob     = clean($in['dob'] ?? '', 10);
    $contact = clean($in['contact'] ?? '', 20);
    $bio     = clean_text($in['bio'] ?? '', 500);

    if ($name === '') {
        if ($required) fail(422, 'Enter your full name.');
    } elseif (!preg_match('/^[\p{L}\p{M}][\p{L}\p{M} .\'-]{1,79}$/u', $name)) {
        fail(422, 'Name can only contain letters, spaces, dots, hyphens and apostrophes (2-80 characters).');
    }

    $age = null;
    if ($dob === '') {
        if ($required) fail(422, 'Enter your date of birth.');
    } else {
        $d = DateTime::createFromFormat('!Y-m-d', $dob);
        if (!$d || $d->format('Y-m-d') !== $dob) fail(422, 'Enter a valid date of birth.');
        if ($d > new DateTime('today')) fail(422, 'Date of birth cannot be in the future.');
        $age = calc_age($dob);
        if ($age < 13) fail(422, 'You must be at least 13 years old.');
        if ($age > 120) fail(422, 'Enter a valid date of birth.');
    }

    if ($contact !== '') {
        $digits = preg_replace('/\D/', '', $contact);
        if (!preg_match('/^\+?[0-9\s\-()]+$/', $contact) || strlen($digits) < 7 || strlen($digits) > 15) {
            fail(422, 'Enter a valid contact number (7-15 digits).');
        }
    }

    $interests = [];
    foreach (explode(',', (string)($in['interests'] ?? '')) as $i) {
        $i = clean_text($i, 30);
        if ($i === '') continue;
        if (mb_strlen($i) < 2) fail(422, 'Each interest must be at least 2 characters.');
        if (!in_array(mb_strtolower($i), array_map('mb_strtolower', $interests), true)) $interests[] = $i;
    }
    if (count($interests) > 10) fail(422, 'You can add up to 10 interests.');

    return compact('name', 'dob', 'age', 'contact', 'bio', 'interests');
}

/* ---------- connections ---------- */

function db(): PDO
{
    static $pdo = null;

    if (!$pdo) {
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
            env('MYSQL_HOST', '127.0.0.1'),
            env('MYSQL_PORT', '3306'),
            env('MYSQL_DATABASE', 'authapp')
        );

        $pdo = new PDO(
            $dsn,
            env('MYSQL_USER'),
            env('MYSQL_PASSWORD'),
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::MYSQL_ATTR_SSL_CA => __DIR__ . '/../certs/isrgrootx1.pem',
                PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT => true,
            ]
        );
    }

    return $pdo;
}


function profiles(): MongoDB\Collection
{
    static $col = null;
    if (!$col) {
        $client = new MongoDB\Client(env('MONGO_URI', 'mongodb://127.0.0.1:27017'));
        $col = $client->selectCollection(env('MONGO_DB', 'authapp'), 'profiles');
        $col->createIndex(['user_id' => 1], ['unique' => true]);
    }
    return $col;
}


function redis(): Redis
{
    static $r = null;

    if (!$r) {
        $r = new Redis();

        $host = (string)env('REDIS_HOST', '127.0.0.1');
        $port = (int)env('REDIS_PORT', '6379');

        if (strtolower((string)env('REDIS_TLS', 'false')) === 'true') {
            $host = 'tls://' . $host;
        }

        $r->connect($host, $port, 5.0);

        if ($pw = env('REDIS_PASSWORD')) {
            $r->auth($pw);
        }
    }

    return $r;
}

/* ---------- sessions (stored in Redis) ---------- */
function session_ttl(): int
{
    return (int)env('SESSION_TTL', '86400');
}

function create_session(int $userId, string $username): string
{
    $token = bin2hex(random_bytes(32));
    $r = redis();
    $r->setex("session:$token", session_ttl(), json_encode(['uid' => $userId, 'username' => $username]));
    $r->sAdd("user_sessions:$userId", $token);
    $r->expire("user_sessions:$userId", session_ttl());
    return $token;
}

/** Signs the user out everywhere (used after a password reset). */
function destroy_user_sessions(int $userId): void
{
    $r = redis();
    foreach ($r->sMembers("user_sessions:$userId") as $t) $r->del("session:$t");
    $r->del("user_sessions:$userId");
}

function auth_token(): ?string
{
    $t = $_SERVER['HTTP_X_AUTH_TOKEN'] ?? '';
    return preg_match('/^[a-f0-9]{64}$/', $t) ? $t : null;
}

/** Returns ['uid' => int, 'username' => string] or ends the request with 401. */
function require_auth(): array
{
    $token = auth_token();
    $raw = $token ? redis()->get("session:$token") : false;
    if ($raw === false) fail(401, 'Your session has expired. Please log in again.');
    $data = json_decode($raw, true);
    redis()->expire("session:$token", session_ttl()); // sliding expiry keeps active users signed in
    redis()->expire("user_sessions:" . $data['uid'], session_ttl());
    return $data;
}

/* ---------- brute-force protection ---------- */
function rate_limit(string $key, int $max, int $windowSeconds): void
{
    $r = redis();
    $n = $r->incr($key);
    if ($n === 1) $r->expire($key, $windowSeconds);
    if ($n > $max) fail(429, 'Too many attempts. Please wait a while and try again.');
}

/* ---------- email ---------- */
function send_mail(string $to, string $subject, string $body): void
{
    if (env('MAIL_MODE', 'log') !== 'smtp') {
        error_log("[MAIL:log] To: $to | Subject: $subject | $body");
        return;
    }
    $m = new \PHPMailer\PHPMailer\PHPMailer(true);
    $m->isSMTP();
    $m->Host       = (string)env('SMTP_HOST');
    $m->Port       = (int)env('SMTP_PORT', '587');
    $m->SMTPAuth   = true;
    $m->Username   = (string)env('SMTP_USER');
    $m->Password   = (string)env('SMTP_PASS');
    $m->SMTPSecure = (string)env('SMTP_SECURE', 'tls');
    $m->CharSet    = 'UTF-8';
    $m->setFrom((string)env('MAIL_FROM', env('SMTP_USER')), (string)env('MAIL_FROM_NAME', 'Your Profile App'));
    $m->addAddress($to);
    $m->Subject = $subject;
    $m->Body    = $body;
    $m->send();
    error_log("[MAIL:sent] to $to");
} 
