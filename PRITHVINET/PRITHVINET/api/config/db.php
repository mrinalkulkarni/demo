<?php
// ⚡ CORS headers MUST come first — before ANY output or DB errors
// So that fetch() always gets a valid JSON response body
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'prithvinet');

function getDB() {
    static $conn = null;
    if ($conn === null) {
        $conn = @new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
        if ($conn->connect_error) {
            http_response_code(503);
            echo json_encode([
                'error' => 'Database is currently unavailable. Please try again later.',
                'code'  => 'DB_UNAVAILABLE'
            ]);
            exit;
        }
        $conn->set_charset('utf8mb4');
    }
    return $conn;
}

function jsonResponse($data, $code = 200) {
    http_response_code($code);
    echo json_encode($data);
    exit;
}

// corsHeaders() kept for backward-compat calls in login.php / signup.php
// (it now does nothing since headers already sent above, but won't break)
function corsHeaders() {
    // Headers already sent from db.php top-level — nothing to do here
}
