<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require_method('GET', 'POST');

const BAD_LINK = 'This reset link is invalid or has expired.';

$src   = $_SERVER['REQUEST_METHOD'] === 'GET' ? $_GET : $_POST;
$token = (string)($src['token'] ?? '');
if (!preg_match('/^[a-f0-9]{64}$/', $token)) fail(400, BAD_LINK);

$key = 'reset:' . hash('sha256', $token);
$uid = redis()->get($key);
if ($uid === false) fail(400, BAD_LINK);

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    json_out(200, ['success' => true]); // lets the page check the link before showing the form
}

rate_limit('reset_ip:' . hash('sha256', $_SERVER['REMOTE_ADDR'] ?? 'unknown'), 10, 3600);

$password = (string)($_POST['password'] ?? '');
$confirm  = (string)($_POST['confirm_password'] ?? '');

$stmt = db()->prepare('SELECT username FROM users WHERE id = ?');
$stmt->execute([(int)$uid]);
$user = $stmt->fetch();
if (!$user) fail(400, BAD_LINK);

if ($err = validate_password($password, $user['username'])) fail(422, $err);
if ($password !== $confirm) fail(422, 'Passwords do not match.');

db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
    ->execute([password_hash($password, PASSWORD_DEFAULT), (int)$uid]);

redis()->del($key);                    // the link works only once
destroy_user_sessions((int)$uid);      // sign out every device

json_out(200, ['success' => true, 'message' => 'Password updated. You can log in now.']);
