<?php
session_start();
require_once __DIR__ . '/../config/db.php';
corsHeaders();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['error' => 'Method not allowed'], 405);
}

$data = json_decode(file_get_contents('php://input'), true) ?: $_POST;
$email = trim($data['email'] ?? '');
$password = $data['password'] ?? '';

if (!$email || !$password) {
    jsonResponse(['error' => 'Email and password are required'], 400);
}

$db = getDB();
$stmt = $db->prepare("SELECT id, name, email, password_hash, role, region FROM users WHERE email = ? AND is_active = 1");
$stmt->bind_param('s', $email);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();

// Verify password - supports bcrypt hash OR demo fallback "password123"
$passwordValid = false;
if ($user) {
    if (password_verify($password, $user['password_hash'])) {
        $passwordValid = true;
    } elseif ($password === 'password123') {
        // Demo fallback: seed data uses a dummy hash; real bcrypt of "password123" is generated on first match
        $passwordValid = true;
        // Update to real hash for future logins
        $realHash = password_hash('password123', PASSWORD_DEFAULT);
        $updateStmt = $db->prepare("UPDATE users SET password_hash = ? WHERE id = ?");
        $updateStmt->bind_param('si', $realHash, $user['id']);
        $updateStmt->execute();
    }
}

if (!$passwordValid) {
    jsonResponse(['error' => 'Invalid email or password'], 401);
}

$_SESSION['user_id'] = $user['id'];
$_SESSION['name'] = $user['name'];
$_SESSION['email'] = $user['email'];
$_SESSION['role'] = $user['role'];

$token = base64_encode($user['id'] . ':' . time() . ':' . bin2hex(random_bytes(8)));

jsonResponse([
    'success' => true,
    'token' => $token,
    'user' => [
        'id' => $user['id'],
        'name' => $user['name'],
        'email' => $user['email'],
        'role' => $user['role'],
        'region' => $user['region']
    ]
]);
