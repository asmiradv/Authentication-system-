<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require_method('POST');

$identifier = clean($_POST['identifier'] ?? '', 255);
$password   = (string)($_POST['password'] ?? '');
if ($identifier === '' || $password === '') {
    fail(422, 'Enter your username or email and your password.');
}

$ip  = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
$key = 'login_attempts:' . hash('sha256', $ip . '|' . strtolower($identifier));
rate_limit($key, 5, 900);

$stmt = db()->prepare('SELECT id, username, password_hash FROM users WHERE username = ? OR email = ? LIMIT 1');
$stmt->execute([$identifier, strtolower($identifier)]);
$user = $stmt->fetch();

// Always run a hash check so response time doesn't reveal whether the account exists
$dummy = '$2y$10$.vGA1O9wmRjrwAVXD98HNOgsNpDczlqm3Jq7KnEd1rVAGv3Fykk1a';
$ok = password_verify($password, $user['password_hash'] ?? $dummy);
if (!$user || !$ok) {
    fail(401, 'Incorrect username/email or password.');
}

redis()->del($key);
$token = create_session((int)$user['id'], $user['username']);

json_out(200, [
    'success'  => true,
    'message'  => 'Logged in.',
    'token'    => $token,
    'username' => $user['username'],
]);
