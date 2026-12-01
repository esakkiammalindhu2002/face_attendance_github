
<?php

// =====================================================
// CORS SETTINGS
// =====================================================

$allowedOrigins = [
    'https://localhost',
    'https://iot-projects.eweb.org.in'
];

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';

if (in_array($origin, $allowedOrigins, true)) {
    header("Access-Control-Allow-Origin: $origin");
}

header('Vary: Origin');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Accept');
header('Access-Control-Max-Age: 86400');
header('Content-Type: application/json; charset=utf-8');

// Handle Android WebView CORS preflight
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// =====================================================
// DATABASE CONNECTION
// =====================================================

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    $db = new mysqli(
        'localhost',
        'u916859548_iot_project26',
        'YOUR_NEW_DATABASE_PASSWORD',
        'u916859548_iot_project26'
    );

    $db->set_charset('utf8mb4');

} catch (Throwable $e) {
    error_log('Database connection error: ' . $e->getMessage());

    http_response_code(500);

    echo json_encode([
        'ok' => false,
        'msg' => 'Database connection failed'
    ]);

    exit;
}

// =====================================================
// READ REQUEST
// =====================================================

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);

    echo json_encode([
        'ok' => false,
        'msg' => 'POST method required'
    ]);

    exit;
}

$data = json_decode(file_get_contents('php://input'), true);

if (!is_array($data)) {
    http_response_code(400);

    echo json_encode([
        'ok' => false,
        'msg' => 'Invalid JSON request'
    ]);

    exit;
}

$action = $_GET['action'] ?? '';

// =====================================================
// JSON RESPONSE
// =====================================================

function reply($ok, $msg, $extra = [])
{
    echo json_encode(
        array_merge(
            [
                'ok' => $ok,
                'msg' => $msg
            ],
            $extra
        )
    );

    exit;
}

// =====================================================
// VALIDATE FACE VECTOR
// =====================================================

function validateFaceVector($face)
{
    if (!is_array($face) || count($face) !== 128) {
        return false;
    }

    foreach ($face as $value) {
        if (!is_numeric($value) || !is_finite((float)$value)) {
            return false;
        }
    }

    return true;
}

// =====================================================
// COSINE SIMILARITY
// =====================================================

function cosineSimilarity(array $vecA, array $vecB): float
{
    if (count($vecA) !== 128 || count($vecB) !== 128) {
        throw new InvalidArgumentException(
            'Face embedding dimensions must be 128'
        );
    }

    $vecA = array_values($vecA);
    $vecB = array_values($vecB);

    $dot = 0.0;
    $normA = 0.0;
    $normB = 0.0;

    foreach ($vecA as $i => $valA) {
        $valA = (float)$valA;
        $valB = (float)$vecB[$i];

        $dot += $valA * $valB;
        $normA += $valA * $valA;
        $normB += $valB * $valB;
    }

    if ($normA == 0.0 || $normB == 0.0) {
        throw new InvalidArgumentException(
            'Invalid zero face embedding'
        );
    }

    $score = $dot / (sqrt($normA) * sqrt($normB));

    return max(-1.0, min(1.0, $score));
}

// =====================================================
// REGISTER USER
// =====================================================

if ($action === 'register') {

    $name = trim((string)($data['username'] ?? ''));
    $code = trim((string)($data['userId'] ?? ''));
    $face = $data['face'] ?? [];

    if ($name === '' || $code === '') {
        reply(false, 'Username and ID are required');
    }

    if (!validateFaceVector($face)) {
        reply(false, 'Invalid face data. Please capture your face again');
    }

    $faceJson = json_encode($face);

    if ($faceJson === false) {
        reply(false, 'Could not encode face data');
    }

    try {

        $st = $db->prepare(
            'INSERT INTO userss
            (username, user_code, face_vector)
            VALUES (?, ?, ?)'
        );

        $st->bind_param('sss', $name, $code, $faceJson);

        $st->execute();

        reply(true, 'Registered successfully', [
            'user_id' => $db->insert_id
        ]);

    } catch (mysqli_sql_exception $e) {

        if ((int)$e->getCode() === 1062) {
            reply(false, 'Username or ID already used');
        }

        error_log('Registration error: ' . $e->getMessage());

        reply(false, 'Registration failed. Please try again');
    }
}

// =====================================================
// LOGIN USER
// =====================================================

if ($action === 'login') {

    $name = trim((string)($data['username'] ?? ''));
    $code = trim((string)($data['userId'] ?? ''));

    if ($name === '' || $code === '') {
        reply(false, 'Username and ID are required');
    }

    try {

        $st = $db->prepare(
            'SELECT id, username
             FROM userss
             WHERE username = ? AND user_code = ?'
        );

        $st->bind_param('ss', $name, $code);

        $st->execute();

        $user = $st->get_result()->fetch_assoc();

        if ($user) {
            reply(true, 'Login successful', [
                'user' => $user
            ]);
        }

        reply(false, 'Wrong username or ID');

    } catch (Throwable $e) {

        error_log('Login error: ' . $e->getMessage());

        reply(false, 'Login failed. Please try again');
    }
}

// =====================================================
// MARK ATTENDANCE
// =====================================================

if ($action === 'attendance') {

    $id = (int)($data['id'] ?? 0);
    $liveFace = $data['face'] ?? [];

    if ($id <= 0) {
        reply(false, 'Invalid user ID');
    }

    if (!validateFaceVector($liveFace)) {
        reply(false, 'Invalid live face data. Please scan again');
    }

    try {

        // Fetch registered face descriptor

        $st = $db->prepare(
            'SELECT face_vector
             FROM userss
             WHERE id = ?'
        );

        $st->bind_param('i', $id);

        $st->execute();

        $row = $st->get_result()->fetch_assoc();

        if (!$row) {
            reply(false, 'User not found');
        }

        // Decode stored face descriptor

        $savedFace = json_decode(
            $row['face_vector'],
            true
        );

        if (!validateFaceVector($savedFace)) {
            reply(false, 'Registered face data is invalid');
        }

        // Compare face descriptors

        $similarity = cosineSimilarity(
            $savedFace,
            $liveFace
        );

        // Initial threshold. Calibrate using real test samples.
        $threshold = 0.60;

        if ($similarity < $threshold) {

            reply(false, 'Face does not match', [
                'similarity' => round($similarity, 4)
            ]);
        }

        // Insert attendance
        // Unique index prevents duplicate attendance per day.

        $st = $db->prepare(
            'INSERT INTO face_attendance
             (user_id, att_date)
             VALUES (?, CURDATE())'
        );

        $st->bind_param('i', $id);

        $st->execute();

        reply(true, 'Attendance registered successfully', [
            'similarity' => round($similarity, 4),
            'user_id' => $id,
            'date' => date('Y-m-d')
        ]);

    } catch (mysqli_sql_exception $e) {

        if ((int)$e->getCode() === 1062) {

            reply(true, 'Attendance already registered today');
        }

        error_log('Attendance database error: ' . $e->getMessage());

        reply(false, 'Attendance database error');

    } catch (Throwable $e) {

        error_log('Attendance verification error: ' . $e->getMessage());

        reply(false, 'Face verification failed. Please try again');
    }
}

// =====================================================
// UNKNOWN ACTION
// =====================================================

reply(false, 'Unknown action');

?>
