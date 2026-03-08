<?php
session_start();
require_once __DIR__ . '/../config/db.php';
corsHeaders();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['error' => 'Method not allowed'], 405);
}

$data = json_decode(file_get_contents('php://input'), true) ?: $_POST;
$name = trim($data['name'] ?? '');
$email = trim($data['email'] ?? '');
$password = $data['password'] ?? '';
$role = $data['role'] ?? 'citizen';
$region = trim($data['region'] ?? '');

if (!$name || !$email || !$password) {
    jsonResponse(['error' => 'Name, email and password are required'], 400);
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    jsonResponse(['error' => 'Invalid email address'], 400);
}

if (strlen($password) < 6) {
    jsonResponse(['error' => 'Password must be at least 6 characters'], 400);
}

$allowedRoles = ['citizen', 'industry_user', 'monitoring_team', 'regional_officer', 'super_admin'];
if (!in_array($role, $allowedRoles)) {
    $role = 'citizen';
}

$db = getDB();
$check = $db->prepare("SELECT id FROM users WHERE email = ?");
$check->bind_param('s', $email);
$check->execute();
if ($check->get_result()->num_rows > 0) {
    jsonResponse(['error' => 'Email already registered'], 409);
}

$hash = password_hash($password, PASSWORD_DEFAULT);
$stmt = $db->prepare("INSERT INTO users (name, email, password_hash, role, region) VALUES (?, ?, ?, ?, ?)");
$stmt->bind_param('sssss', $name, $email, $hash, $role, $region);

if ($stmt->execute()) {
    $userId = $db->insert_id;
    $token = base64_encode($userId . ':' . time() . ':' . bin2hex(random_bytes(8)));
    jsonResponse([
        'success' => true,
        'token' => $token,
        'user' => ['id' => $userId, 'name' => $name, 'email' => $email, 'role' => $role, 'region' => $region]
    ], 201);
} else {
    jsonResponse(['error' => 'Registration failed. Please try again.'], 500);
}
