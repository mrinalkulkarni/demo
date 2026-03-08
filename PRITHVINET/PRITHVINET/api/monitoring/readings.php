<?php
require_once __DIR__ . '/../config/db.php';
corsHeaders();

$db = getDB();
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $type = $_GET['type'] ?? '';
    $stationId = intval($_GET['station_id'] ?? 0);
    $limit = min(intval($_GET['limit'] ?? 50), 500);
    $offset = intval($_GET['offset'] ?? 0);
    $status = $_GET['status'] ?? '';
    
    $sql = "SELECT pr.*, ms.name as station_name, ms.region, u.name as submitted_by_name
            FROM pollution_readings pr
            LEFT JOIN monitoring_stations ms ON pr.station_id = ms.id
            LEFT JOIN users u ON pr.submitted_by = u.id
            WHERE 1=1";
    $params = [];
    $types = '';
    
    if ($type) { $sql .= " AND pr.type = ?"; $params[] = $type; $types .= 's'; }
    if ($stationId) { $sql .= " AND pr.station_id = ?"; $params[] = $stationId; $types .= 'i'; }
    if ($status) { $sql .= " AND pr.status = ?"; $params[] = $status; $types .= 's'; }
    $sql .= " ORDER BY pr.recorded_at DESC LIMIT ? OFFSET ?";
    $params[] = $limit; $params[] = $offset;
    $types .= 'ii';
    
    $stmt = $db->prepare($sql);
    if ($params) $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();
    $readings = $result->fetch_all(MYSQLI_ASSOC);
    
    // Get totals for KPI
    $kpi = getKPISummary($db);
    
    jsonResponse(['success' => true, 'data' => $readings, 'kpi' => $kpi, 'count' => count($readings)]);

} elseif ($method === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $required = ['station_id', 'type', 'parameter', 'value', 'unit'];
    foreach ($required as $field) {
        if (!isset($data[$field]) || $data[$field] === '') {
            jsonResponse(['error' => "Field '$field' is required"], 400);
        }
    }
    
    $value = floatval($data['value']);
    $status = determineStatus($data['type'], $data['parameter'], $value);
    $aqi = ($data['type'] === 'air') ? calculateAQI($data['parameter'], $value) : null;
    $submittedBy = isset($data['submitted_by']) ? intval($data['submitted_by']) : null;
    
    $stmt = $db->prepare("INSERT INTO pollution_readings (station_id, type, parameter, value, unit, aqi_equivalent, status, submitted_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
    $stmt->bind_param('issdsssi', $data['station_id'], $data['type'], $data['parameter'], $value, $data['unit'], $aqi, $status, $submittedBy);
    
    if ($stmt->execute()) {
        $readingId = $db->insert_id;
        // Auto-generate alert if warning or critical
        if (in_array($status, ['warning', 'critical'])) {
            generateAlert($db, $data, $value, $status, $data['station_id']);
        }
        jsonResponse(['success' => true, 'id' => $readingId, 'status' => $status, 'message' => 'Reading submitted successfully'], 201);
    } else {
        jsonResponse(['error' => 'Failed to submit reading'], 500);
    }
} else {
    jsonResponse(['error' => 'Method not allowed'], 405);
}

function getKPISummary($db) {
    $result = $db->query("SELECT 
        AVG(CASE WHEN type='air' AND parameter='PM2.5' THEN aqi_equivalent END) as avg_aqi,
        AVG(CASE WHEN type='water' AND parameter='BOD' THEN value END) as avg_bod,
        AVG(CASE WHEN type='noise' THEN value END) as avg_noise,
        COUNT(CASE WHEN status='critical' THEN 1 END) as critical_count,
        COUNT(CASE WHEN status='warning' THEN 1 END) as warning_count,
        COUNT(*) as total_readings
        FROM pollution_readings WHERE recorded_at > NOW() - INTERVAL 24 HOUR");
    return $result->fetch_assoc();
}

function determineStatus($type, $param, $value) {
    $thresholds = [
        'air' => [
            'PM2.5' => ['warning' => 60, 'critical' => 120],
            'PM10'  => ['warning' => 100, 'critical' => 200],
            'NO2'   => ['warning' => 80, 'critical' => 150],
            'SO2'   => ['warning' => 40, 'critical' => 80],
            'CO'    => ['warning' => 10, 'critical' => 30],
        ],
        'water' => [
            'BOD'   => ['warning' => 20, 'critical' => 40],
            'DO'    => ['warning' => 5, 'critical' => 3],    // lower is worse
            'pH'    => ['warning' => 8.5, 'critical' => 9],
            'COD'   => ['warning' => 50, 'critical' => 100],
        ],
        'noise' => [
            'Leq'   => ['warning' => 65, 'critical' => 75],
            'Lmax'  => ['warning' => 80, 'critical' => 90],
        ]
    ];
    
    if (isset($thresholds[$type][$param])) {
        $t = $thresholds[$type][$param];
        // For DO, lower is worse
        if ($type === 'water' && $param === 'DO') {
            if ($value < $t['critical']) return 'critical';
            if ($value < $t['warning']) return 'warning';
        } else {
            if ($value >= $t['critical']) return 'critical';
            if ($value >= $t['warning']) return 'warning';
        }
    }
    return 'normal';
}

function calculateAQI($param, $value) {
    // Simplified AQI for PM2.5
    if ($param !== 'PM2.5') return null;
    if ($value <= 12) return round(($value / 12) * 50);
    if ($value <= 35.4) return round(50 + (($value - 12.1) / (35.4 - 12.1)) * 50);
    if ($value <= 55.4) return round(100 + (($value - 35.5) / (55.4 - 35.5)) * 50);
    if ($value <= 150.4) return round(150 + (($value - 55.5) / (150.4 - 55.5)) * 100);
    if ($value <= 250.4) return round(200 + (($value - 150.5) / (250.4 - 150.5)) * 100);
    return min(500, round(300 + (($value - 250.5) / (350.4 - 250.5)) * 100));
}

function generateAlert($db, $data, $value, $status, $stationId) {
    $severity = $status === 'critical' ? 'critical' : 'high';
    $title = ucfirst($data['type']) . ' ' . ucfirst($status) . ' Alert: ' . $data['parameter'];
    $message = "{$data['parameter']} level at {$value} {$data['unit']} exceeds permissible limits at station #{$stationId}.";
    
    $stmt = $db->prepare("INSERT INTO alerts (type, title, message, severity, station_id) VALUES (?, ?, ?, ?, ?)");
    $stmt->bind_param('ssssi', $data['type'], $title, $message, $severity, $stationId);
    $stmt->execute();
}
