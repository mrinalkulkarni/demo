<?php
require_once __DIR__ . '/../config/db.php';
corsHeaders();

$db = getDB();
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $industryId = intval($_GET['industry_id'] ?? 0);
    $status = $_GET['status'] ?? '';
    $region = $_GET['region'] ?? '';
    $limit = min(intval($_GET['limit'] ?? 50), 200);
    
    $sql = "SELECT i.*, 
            COUNT(cr.id) as report_count,
            MAX(cr.report_date) as last_report_date
            FROM industries i
            LEFT JOIN compliance_reports cr ON i.id = cr.industry_id
            WHERE 1=1";
    $params = []; $types = '';
    
    if ($status) { $sql .= " AND i.compliance_status = ?"; $params[] = $status; $types .= 's'; }
    if ($region) { $sql .= " AND i.region LIKE ?"; $params[] = "%$region%"; $types .= 's'; }
    if ($industryId) { $sql .= " AND i.id = ?"; $params[] = $industryId; $types .= 'i'; }
    $sql .= " GROUP BY i.id ORDER BY i.name ASC LIMIT ?";
    $params[] = $limit; $types .= 'i';
    
    $stmt = $db->prepare($sql);
    if ($params) $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $industries = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    
    // Summary stats
    $statsResult = $db->query("SELECT 
        COUNT(*) as total,
        SUM(compliance_status='compliant') as compliant,
        SUM(compliance_status='non-compliant') as non_compliant,
        SUM(compliance_status='under_review') as under_review,
        SUM(compliance_status='pending') as pending
        FROM industries");
    $stats = $statsResult->fetch_assoc();
    
    jsonResponse(['success' => true, 'data' => $industries, 'stats' => $stats]);

} elseif ($method === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $required = ['name','type','region'];
    foreach ($required as $f) {
        if (empty($data[$f])) jsonResponse(['error' => "Field '$f' is required"], 400);
    }
    $stmt = $db->prepare("INSERT INTO industries (name, type, region, lat, lng, contact_name, contact_email, contact_phone, registration_number, compliance_status) VALUES (?,?,?,?,?,?,?,?,?,?)");
    $lat = floatval($data['lat'] ?? 0);
    $lng = floatval($data['lng'] ?? 0);
    $compStatus = $data['compliance_status'] ?? 'pending';
    $regNum = $data['registration_number'] ?? ('IND' . str_pad(rand(100,999), 3, '0', STR_PAD_LEFT));
    $stmt->bind_param('sssddsssss', $data['name'], $data['type'], $data['region'], $lat, $lng, $data['contact_name'], $data['contact_email'], $data['contact_phone'], $regNum, $compStatus);
    if ($stmt->execute()) {
        jsonResponse(['success' => true, 'id' => $db->insert_id], 201);
    } else {
        jsonResponse(['error' => 'Failed to add industry'], 500);
    }
} else {
    jsonResponse(['error' => 'Method not allowed'], 405);
}
