<?php
require_once __DIR__ . '/../config/db.php';

function requireAuth() {
    session_start();
    if (!isset($_SESSION['user_id'])) {
        // Check for token in header
        $headers = getallheaders();
        $token = $headers['Authorization'] ?? '';
        if (!$token || !validateToken($token)) {
            jsonResponse(['error' => 'Unauthorized. Please login.'], 401);
        }
    }
    return $_SESSION;
}

function requireRole($roles) {
    $session = requireAuth();
    $userRole = $session['role'] ?? '';
    if (is_string($roles)) $roles = [$roles];
    if (!in_array($userRole, $roles)) {
        jsonResponse(['error' => 'Access denied. Insufficient permissions.'], 403);
    }
    return $session;
}

function validateToken($token) {
    // Simple token validation using session store
    $token = str_replace('Bearer ', '', $token);
    $db = getDB();
    $stmt = $db->prepare("SELECT id, name, email, role FROM users WHERE id = ? AND is_active = 1");
    $decoded = base64_decode($token);
    if (!$decoded) return false;
    $parts = explode(':', $decoded);
    if (count($parts) < 2) return false;
    $userId = intval($parts[0]);
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();
    if ($user) {
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['name'] = $user['name'];
        $_SESSION['email'] = $user['email'];
        $_SESSION['role'] = $user['role'];
        return true;
    }
    return false;
}

function getCurrentUser() {
    if (!isset($_SESSION)) session_start();
    return [
        'id' => $_SESSION['user_id'] ?? null,
        'name' => $_SESSION['name'] ?? null,
        'email' => $_SESSION['email'] ?? null,
        'role' => $_SESSION['role'] ?? null
    ];
}
