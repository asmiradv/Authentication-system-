<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require_method('POST');

$username = clean($_POST['username'] ?? '', 30);
$email    = strtolower(clean($_POST['email'] ?? '', 255));
$password = (string)($_POST['password'] ?? '');
$confirm  = (string)($_POST['confirm_password'] ?? '');

if (!preg_match('/^[A-Za-z0-9_]{3,30}$/', $username)) {
    fail(422, 'Username must be 3-30 characters: letters, numbers or underscores.');
}
if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fail(422, 'Enter a valid email address.');
}
if ($err = validate_password($password, $username)) {
    fail(422, $err);
}
if ($password !== $confirm) {
    fail(422, 'Passwords do not match.');
}
$profile = parse_profile($_POST, true);

$pdo = db();
$stmt = $pdo->prepare('SELECT username, email FROM users WHERE username = ? OR email = ? LIMIT 1');
$stmt->execute([$username, $email]);
if ($row = $stmt->fetch()) {
    fail(409, strcasecmp($row['username'], $username) === 0
        ? 'That username is already taken.'
        : 'An account with that email already exists.');
}

try {
    $ins = $pdo->prepare('INSERT INTO users (username, email, password_hash) VALUES (?, ?, ?)');
    $ins->execute([$username, $email, password_hash($password, PASSWORD_DEFAULT)]);
} catch (PDOException $e) {
    if ($e->getCode() === '23000') fail(409, 'That username or email is already registered.');
    throw $e;
}
$userId = (int)$pdo->lastInsertId();

// Save the profile document in MongoDB
try {
    profiles()->insertOne(['user_id' => $userId] + $profile + ['created_at' => new MongoDB\BSON\UTCDateTime()]);
} catch (Throwable $e) {
    $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$userId]); // keep both stores consistent
    throw $e;
}

json_out(201, ['success' => true, 'message' => 'Account created. You can log in now.']);
