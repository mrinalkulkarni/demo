<?php
require_once __DIR__ . '/../config/db.php';
corsHeaders();

$db = getDB();
$reportId = intval($_GET['id'] ?? 0);
$industryId = intval($_GET['industry_id'] ?? 0);
$limit = min(intval($_GET['limit'] ?? 50), 200);

$sql = "SELECT cr.*, i.name as industry_name, i.type as industry_type, i.region, u.name as submitted_by_name
        FROM compliance_reports cr
        JOIN industries i ON cr.industry_id = i.id
        LEFT JOIN users u ON cr.submitted_by = u.id
        WHERE 1=1";
$params = []; $types = '';

if ($reportId) { $sql .= " AND cr.id = ?"; $params[] = $reportId; $types .= 'i'; }
if ($industryId) { $sql .= " AND cr.industry_id = ?"; $params[] = $industryId; $types .= 'i'; }
$sql .= " ORDER BY cr.report_date DESC LIMIT ?";
$params[] = $limit; $types .= 'i';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $stmt = $db->prepare($sql);
    if ($params) $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $reports = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    jsonResponse(['success' => true, 'data' => $reports]);
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    if (empty($data['industry_id']) || empty($data['report_date'])) {
        jsonResponse(['error' => 'industry_id and report_date are required'], 400);
    }
    $status = 'under_review';
    // Auto determine status based on values
    $aqi = floatval($data['aqi_value'] ?? 0);
    $bod = floatval($data['water_bod'] ?? 0);
    $noise = floatval($data['noise_db'] ?? 0);
    if (($aqi > 200) || ($bod > 40) || ($noise > 90)) $status = 'non-compliant';
    elseif (($aqi <= 100) && ($bod <= 20) && ($noise <= 70)) $status = 'compliant';
    
    $stmt = $db->prepare("INSERT INTO compliance_reports (industry_id, report_date, aqi_value, water_bod, water_do, noise_db, so2_level, nox_level, pm25_level, pm10_level, status, remarks, submitted_by) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)");
    $submittedBy = isset($data['submitted_by']) ? intval($data['submitted_by']) : null;
    $stmt->bind_param('isddddddddss i', $data['industry_id'], $data['report_date'], $aqi, $data['water_bod']??0, $data['water_do']??0, $noise, $data['so2_level']??0, $data['nox_level']??0, $data['pm25_level']??0, $data['pm10_level']??0, $status, $data['remarks']??'', $submittedBy);
    
    // Update industry compliance status
    $updateStmt = $db->prepare("UPDATE industries SET compliance_status = ? WHERE id = ?");
    $updateStmt->bind_param('si', $status, $data['industry_id']);
    $updateStmt->execute();
    
    if ($stmt->execute()) {
        jsonResponse(['success' => true, 'id' => $db->insert_id, 'status' => $status], 201);
    } else {
        jsonResponse(['error' => 'Failed to submit report'], 500);
    }
}
