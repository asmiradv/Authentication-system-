<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require_method('POST');

$email = strtolower(clean($_POST['email'] ?? '', 255));
if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fail(422, 'Enter a valid email address.');
}

$ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
rate_limit('forgot_ip:' . hash('sha256', $ip), 10, 3600);
rate_limit('forgot_email:' . hash('sha256', $email), 3, 3600);

// Same answer whether or not the account exists, so nobody can probe for registered emails
$response = [
    'success' => true,
    'message' => 'If an account exists for that email, a reset link is on its way. It works for 15 minutes.',
];

$stmt = db()->prepare('SELECT id, username FROM users WHERE email = ? LIMIT 1');
$stmt->execute([$email]);
$user = $stmt->fetch();

if ($user) {
    $token = bin2hex(random_bytes(32));
    redis()->setex('reset:' . hash('sha256', $token), 900, (string)$user['id']); // only the hash is stored
    $link = rtrim((string)env('APP_URL', 'http://localhost:8080'), '/') . '/reset.html?token=' . $token;

    try {
        send_mail($email, 'Reset your password',
            "Hi {$user['username']},\n\nUse this link to set a new password (valid for 15 minutes):\n$link\n\n" .
            "If you did not ask for this, you can ignore this email.");
    } catch (Throwable $e) {
        error_log('Mail failed: ' . $e->getMessage()); // still answer normally
    }

}

json_out(200, $response);
