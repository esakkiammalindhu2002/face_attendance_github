<?php
// Upload this file next to index.html in public_html/Face_attendance/

header('Content-Type: application/json; charset=utf-8');

// DATABASE CONNECTION
// Replace these credentials with your updated Hostinger credentials.
// The original connection line from your uploaded file is preserved below.
$db = new mysqli('localhost', 'u916859548_iot_project26', 'Edot@2586885', 'u916859548_iot_project26');

if ($db->connect_error) {
    error_log('Database connection failed: ' . $db->connect_error);
    http_response_code(500);
    echo json_encode(['ok' => false, 'msg' => 'Database connection failed']);
    exit;
}

$db->set_charset('utf8mb4');

// READ REQUEST
$data = json_decode(file_get_contents('php://input'), true);
$action = $_GET['action'] ?? '';

function reply($ok, $msg, $extra = []) {
    echo json_encode(array_merge(['ok' => $ok, 'msg' => $msg], $extra));
    exit;
}

// Validate the 128-dimensional face descriptor used by this application.
function validateFaceVector($face) {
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

// COSINE SIMILARITY
function cosineSimilarity(array $vecA, array $vecB): float {
    if (count($vecA) !== 128 || count($vecB) !== 128) {
        throw new InvalidArgumentException('Face embedding dimensions must be 128');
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
        throw new InvalidArgumentException('Invalid zero face embedding');
    }

    $score = $dot / (sqrt($normA) * sqrt($normB));
    return max(-1.0, min(1.0, $score));
}

// REGISTER
if ($action === 'register') {
    $name = trim($data['username'] ?? '');
    $code = trim($data['userId'] ?? '');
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
            'INSERT INTO userss (username, user_code, face_vector) VALUES (?, ?, ?)'
        );
        $st->bind_param('sss', $name, $code, $faceJson);
        $st->execute();
        reply(true, 'Registered successfully');
    } catch (mysqli_sql_exception $e) {
        if ((int)$e->getCode() === 1062) {
            reply(false, 'Username or ID already used');
        }
        error_log('Registration error: ' . $e->getMessage());
        reply(false, 'Registration failed. Please try again');
    }
}

// LOGIN
if ($action === 'login') {
    $name = trim($data['username'] ?? '');
    $code = trim($data['userId'] ?? '');

    if ($name === '' || $code === '') {
        reply(false, 'Username and ID are required');
    }

    try {
        $st = $db->prepare(
            'SELECT id, username FROM userss WHERE username = ? AND user_code = ?'
        );
        $st->bind_param('ss', $name, $code);
        $st->execute();
        $user = $st->get_result()->fetch_assoc();

        if ($user) {
            reply(true, 'Login successful', ['user' => $user]);
        }

        reply(false, 'Wrong username or ID');
    } catch (Throwable $e) {
        error_log('Login error: ' . $e->getMessage());
        reply(false, 'Login failed. Please try again');
    }
}

// ATTENDANCE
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
        // Fetch the registered face descriptor.
        $st = $db->prepare('SELECT face_vector FROM userss WHERE id = ?');
        $st->bind_param('i', $id);
        $st->execute();
        $row = $st->get_result()->fetch_assoc();

        if (!$row) {
            reply(false, 'User not found');
        }

        $savedFace = json_decode($row['face_vector'], true);

        if (!validateFaceVector($savedFace)) {
            reply(false, 'Registered face data is invalid');
        }

        // Compare registered and live face descriptors.
        $similarity = cosineSimilarity($savedFace, $liveFace);
        $threshold = 0.60; // Initial value; calibrate with real test samples.

        if ($similarity < $threshold) {
            reply(false, 'Face does not match', [
                'similarity' => round($similarity, 4)
            ]);
        }

        // Insert one attendance record per user per day.
        // The unique index on (user_id, att_date) handles duplicates.
        $st = $db->prepare(
            'INSERT INTO face_attendance (user_id, att_date) VALUES (?, CURDATE())'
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
        reply(false, 'Attendance database error. Check the server error log');

    } catch (Throwable $e) {
        error_log('Attendance verification error: ' . $e->getMessage());
        reply(false, 'Face verification failed. Please try again');
    }
}

reply(false, 'Unknown action');
?>
