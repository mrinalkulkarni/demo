<?php
require_once __DIR__ . '/../config/db.php';
corsHeaders();

$db = getDB();

// Trend data for charts
$period = $_GET['period'] ?? '30'; // days
$type = $_GET['type'] ?? 'air';
$region = $_GET['region'] ?? '';

// Monthly trend
$trendSql = "SELECT 
    DATE_FORMAT(recorded_at, '%Y-%m-%d') as date,
    AVG(value) as avg_value,
    MAX(value) as max_value,
    MIN(value) as min_value,
    COUNT(*) as reading_count,
    parameter
    FROM pollution_readings pr
    LEFT JOIN monitoring_stations ms ON pr.station_id = ms.id
    WHERE pr.type = ? AND pr.recorded_at > NOW() - INTERVAL {$period} DAY";
$params = [$type]; $types = 's';
if ($region) { $trendSql .= " AND ms.region LIKE ?"; $params[] = "%$region%"; $types .= 's'; }
$trendSql .= " GROUP BY DATE_FORMAT(recorded_at, '%Y-%m-%d'), parameter ORDER BY date ASC";

$stmt = $db->prepare($trendSql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$trend = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Status breakdown
$statusResult = $db->query("SELECT status, COUNT(*) as count FROM pollution_readings 
    WHERE recorded_at > NOW() - INTERVAL 30 DAY GROUP BY status");
$statusBreakdown = $statusResult->fetch_all(MYSQLI_ASSOC);

// Region comparison
$regionResult = $db->query("SELECT ms.region, AVG(pr.value) as avg_value, pr.type
    FROM pollution_readings pr
    JOIN monitoring_stations ms ON pr.station_id = ms.id
    WHERE pr.recorded_at > NOW() - INTERVAL 30 DAY
    GROUP BY ms.region, pr.type
    ORDER BY ms.region");
$regionData = $regionResult->fetch_all(MYSQLI_ASSOC);

// Hourly today
$hourlyResult = $db->query("SELECT HOUR(recorded_at) as hour, AVG(value) as avg_value, type
    FROM pollution_readings
    WHERE DATE(recorded_at) = CURDATE()
    GROUP BY HOUR(recorded_at), type
    ORDER BY hour");
$hourlyData = $hourlyResult->fetch_all(MYSQLI_ASSOC);

// Compliance reports trend
$compResult = $db->query("SELECT 
    DATE_FORMAT(report_date, '%Y-%m') as month,
    SUM(status='compliant') as compliant,
    SUM(status='non-compliant') as non_compliant,
    SUM(status='under_review') as under_review,
    COUNT(*) as total
    FROM compliance_reports
    GROUP BY DATE_FORMAT(report_date, '%Y-%m')
    ORDER BY month DESC LIMIT 12");
$compTrend = $compResult->fetch_all(MYSQLI_ASSOC);

jsonResponse([
    'success' => true,
    'trend' => $trend,
    'status_breakdown' => $statusBreakdown,
    'region_comparison' => $regionData,
    'hourly' => $hourlyData,
    'compliance_trend' => $compTrend
]);
