<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require_method('GET', 'POST');

$auth = require_auth();
$uid  = (int)$auth['uid'];

function load_profile(int $uid): array
{
    $doc = profiles()->findOne(['user_id' => $uid], ['typeMap' => ['root' => 'array', 'document' => 'array', 'array' => 'array']]);
    $doc = $doc ?: [];
    $dob = $doc['dob'] ?? '';
    return [
        'name'      => $doc['name'] ?? '',
        'dob'       => $dob,
        'age'       => $dob !== '' ? calc_age($dob) : null, // always current
        'contact'   => $doc['contact'] ?? '',
        'bio'       => $doc['bio'] ?? '',
        'interests' => $doc['interests'] ?? [],
    ];
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $stmt = db()->prepare('SELECT username, email, created_at FROM users WHERE id = ?');
    $stmt->execute([$uid]);
    $user = $stmt->fetch();
    if (!$user) fail(401, 'Account not found. Please log in again.');
    json_out(200, ['success' => true, 'user' => $user, 'profile' => load_profile($uid)]);
}

$action = $_POST['action'] ?? '';

if ($action === 'logout') {
    if ($t = auth_token()) redis()->del("session:$t");
    json_out(200, ['success' => true, 'message' => 'Logged out.']);
}

if ($action === 'update') {
    $p = parse_profile($_POST, true);
    profiles()->updateOne(
        ['user_id' => $uid],
        ['$set' => $p + ['updated_at' => new MongoDB\BSON\UTCDateTime()]],
        ['upsert' => true]
    );
    json_out(200, ['success' => true, 'message' => 'Profile saved.', 'profile' => load_profile($uid)]);
}

fail(400, 'Unknown action.');
