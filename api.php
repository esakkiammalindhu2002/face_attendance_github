<?php
// Upload api.php to the same HTTPS hosting account as your MySQL database.
// Replace the four database settings below before deployment. Never commit real credentials.

$DB_HOST = 'localhost';
$DB_NAME = 'YOUR_DATABASE_NAME';
$DB_USER = 'YOUR_DATABASE_USER';
$DB_PASS = 'YOUR_DATABASE_PASSWORD';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

$allowedOrigins = ['https://localhost', 'capacitor://localhost', 'http://localhost'];
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if (in_array($origin, $allowedOrigins, true)) {
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Vary: Origin');
}
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'msg' => 'POST method required']);
    exit;
}

function reply(bool $ok, string $msg, array $extra = [], int $status = 200): void {
    http_response_code($status);
    echo json_encode(array_merge(['ok' => $ok, 'msg' => $msg], $extra));
    exit;
}

function validFace($face): bool {
    if (!is_array($face) || count($face) !== 128) return false;
    foreach ($face as $value) {
        if (!is_numeric($value) || !is_finite((float)$value)) return false;
    }
    return true;
}

function faceDistance(array $a, array $b): float {
    $sum = 0.0;
    for ($i = 0; $i < 128; $i++) {
        $diff = (float)$a[$i] - (float)$b[$i];
        $sum += $diff * $diff;
    }
    return sqrt($sum);
}

try {
    if ($DB_NAME === 'YOUR_DATABASE_NAME' || $DB_USER === 'YOUR_DATABASE_USER' || $DB_PASS === 'YOUR_DATABASE_PASSWORD') {
        reply(false, 'Set your database credentials in api.php first', [], 500);
    }

    $db = new mysqli($DB_HOST, $DB_USER, $DB_PASS, $DB_NAME);
    $db->set_charset('utf8mb4');

    $raw = file_get_contents('php://input');
    $data = json_decode($raw, true);
    if (!is_array($data)) reply(false, 'Invalid JSON request', [], 400);

    $action = $_GET['action'] ?? '';

    if ($action === 'register') {
        $name = trim((string)($data['username'] ?? ''));
        $code = trim((string)($data['userId'] ?? ''));
        $face = $data['face'] ?? null;
        if ($name === '' || $code === '' || strlen($name) > 50 || strlen($code) > 50 || !validFace($face)) {
            reply(false, 'Enter a valid username, ID and capture your face', [], 400);
        }
        $faceJson = json_encode(array_map('floatval', $face));
        $st = $db->prepare('INSERT INTO users (username, user_code, face_vector) VALUES (?, ?, ?)');
        $st->bind_param('sss', $name, $code, $faceJson);
        if (!$st->execute()) {
            if ($st->errno === 1062) reply(false, 'Username or ID is already registered', [], 409);
            reply(false, 'Could not register user', [], 500);
        }
        reply(true, 'Registered successfully');
    }

    if ($action === 'login') {
        $name = trim((string)($data['username'] ?? ''));
        $code = trim((string)($data['userId'] ?? ''));
        if ($name === '' || $code === '') reply(false, 'Enter username and ID', [], 400);
        $st = $db->prepare('SELECT id, username FROM users WHERE username = ? AND user_code = ? LIMIT 1');
        $st->bind_param('ss', $name, $code);
        $st->execute();
        $user = $st->get_result()->fetch_assoc();
        if (!$user) reply(false, 'Wrong username or ID', [], 401);
        reply(true, 'Login successful', ['user' => $user]);
    }

    if ($action === 'attendance') {
        $id = filter_var($data['id'] ?? null, FILTER_VALIDATE_INT);
        $face = $data['face'] ?? null;
        if (!$id || !validFace($face)) reply(false, 'Invalid user or face data', [], 400);

        $st = $db->prepare('SELECT face_vector FROM users WHERE id = ?');
        $st->bind_param('i', $id);
        $st->execute();
        $row = $st->get_result()->fetch_assoc();
        if (!$row) reply(false, 'User not found', [], 404);
        $saved = json_decode($row['face_vector'], true);
        if (!validFace($saved)) reply(false, 'Saved face data is invalid. Please contact admin.', [], 500);
        if (faceDistance($saved, $face) > 0.5) reply(false, 'Face does not match', [], 403);

        $st = $db->prepare('INSERT IGNORE INTO face_attendance (user_id, att_date) VALUES (?, CURDATE())');
        $st->bind_param('i', $id);
        $st->execute();
        if ($st->affected_rows === 0) reply(true, 'Attendance already registered today');
        reply(true, 'Attendance registered successfully');
    }

    reply(false, 'Unknown action', [], 404);
} catch (Throwable $e) {
    // Detailed database errors are intentionally kept out of the public response.
    error_log('Face Attendance API error: ' . $e->getMessage());
    reply(false, 'Server error. Check the PHP error log and database settings.', [], 500);
}
