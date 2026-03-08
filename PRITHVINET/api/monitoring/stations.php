<?php
require_once __DIR__ . '/../config/db.php';
corsHeaders();

$db = getDB();
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $type = $_GET['type'] ?? '';
    $region = $_GET['region'] ?? '';
    
    $sql = "SELECT * FROM monitoring_stations WHERE 1=1";
    $params = [];
    $types = '';
    
    if ($type) { $sql .= " AND type = ?"; $params[] = $type; $types .= 's'; }
    if ($region) { $sql .= " AND region LIKE ?"; $params[] = "%$region%"; $types .= 's'; }
    $sql .= " ORDER BY name ASC";
    
    $stmt = $db->prepare($sql);
    if ($params) $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();
    $stations = $result->fetch_all(MYSQLI_ASSOC);
    
    jsonResponse(['success' => true, 'data' => $stations, 'count' => count($stations)]);

} elseif ($method === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $required = ['name', 'type', 'region', 'lat', 'lng'];
    foreach ($required as $field) {
        if (empty($data[$field])) jsonResponse(['error' => "Field '$field' is required"], 400);
    }
    $stmt = $db->prepare("INSERT INTO monitoring_stations (name, type, region, lat, lng, status, installed_at) VALUES (?, ?, ?, ?, ?, ?, ?)");
    $status = $data['status'] ?? 'active';
    $installed = $data['installed_at'] ?? date('Y-m-d');
    $stmt->bind_param('sssddss', $data['name'], $data['type'], $data['region'], $data['lat'], $data['lng'], $status, $installed);
    if ($stmt->execute()) {
        jsonResponse(['success' => true, 'id' => $db->insert_id, 'message' => 'Station created successfully'], 201);
    } else {
        jsonResponse(['error' => 'Failed to create station'], 500);
    }

} elseif ($method === 'DELETE') {
    $id = intval($_GET['id'] ?? 0);
    if (!$id) jsonResponse(['error' => 'Station ID required'], 400);
    $stmt = $db->prepare("DELETE FROM monitoring_stations WHERE id = ?");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    jsonResponse(['success' => true, 'message' => 'Station deleted']);
} else {
    jsonResponse(['error' => 'Method not allowed'], 405);
}
