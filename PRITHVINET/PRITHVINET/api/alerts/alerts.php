<?php
require_once __DIR__ . '/../config/db.php';
corsHeaders();

$db = getDB();
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $severity = $_GET['severity'] ?? '';
    $type = $_GET['type'] ?? '';
    $isRead = isset($_GET['is_read']) ? intval($_GET['is_read']) : -1;
    $limit = min(intval($_GET['limit'] ?? 50), 200);
    
    $sql = "SELECT a.*, ms.name as station_name, i.name as industry_name
            FROM alerts a
            LEFT JOIN monitoring_stations ms ON a.station_id = ms.id
            LEFT JOIN industries i ON a.industry_id = i.id
            WHERE 1=1";
    $params = []; $types = '';
    
    if ($severity) { $sql .= " AND a.severity = ?"; $params[] = $severity; $types .= 's'; }
    if ($type) { $sql .= " AND a.type = ?"; $params[] = $type; $types .= 's'; }
    if ($isRead >= 0) { $sql .= " AND a.is_read = ?"; $params[] = $isRead; $types .= 'i'; }
    $sql .= " ORDER BY a.created_at DESC LIMIT ?";
    $params[] = $limit; $types .= 'i';
    
    $stmt = $db->prepare($sql);
    if ($params) $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $alerts = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    
    $countResult = $db->query("SELECT 
        COUNT(*) as total,
        SUM(is_read=0) as unread,
        SUM(severity='critical') as critical,
        SUM(severity='high') as high
        FROM alerts");
    $counts = $countResult->fetch_assoc();
    
    jsonResponse(['success' => true, 'data' => $alerts, 'counts' => $counts]);

} elseif ($method === 'POST') {
    // Mark as read or acknowledge
    $data = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $action = $data['action'] ?? 'read';
    $id = intval($data['id'] ?? 0);
    
    if ($action === 'read_all') {
        $db->query("UPDATE alerts SET is_read = 1");
        jsonResponse(['success' => true, 'message' => 'All alerts marked as read']);
    } elseif ($id) {
        if ($action === 'acknowledge') {
            $stmt = $db->prepare("UPDATE alerts SET is_read = 1, is_acknowledged = 1 WHERE id = ?");
        } else {
            $stmt = $db->prepare("UPDATE alerts SET is_read = 1 WHERE id = ?");
        }
        $stmt->bind_param('i', $id);
        $stmt->execute();
        jsonResponse(['success' => true, 'message' => 'Alert updated']);
    } else {
        jsonResponse(['error' => 'Invalid request'], 400);
    }
} else {
    jsonResponse(['error' => 'Method not allowed'], 405);
}
