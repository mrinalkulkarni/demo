<?php
require_once __DIR__ . '/../config/db.php';
corsHeaders();

$db = getDB();
$stationId = intval($_GET['station_id'] ?? 1);
$hours = min(intval($_GET['hours'] ?? 72), 72);

// Get last 7 days of readings to compute trend
$stmt = $db->prepare("SELECT parameter, value, recorded_at
    FROM pollution_readings
    WHERE station_id = ? AND recorded_at > NOW() - INTERVAL 7 DAY
    ORDER BY recorded_at ASC");
$stmt->bind_param('i', $stationId);
$stmt->execute();
$readings = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$stationStmt = $db->prepare("SELECT * FROM monitoring_stations WHERE id = ?");
$stationStmt->bind_param('i', $stationId);
$stationStmt->execute();
$station = $stationStmt->get_result()->fetch_assoc();

// Group by parameter and compute linear regression forecast
$byParam = [];
foreach ($readings as $r) {
    $byParam[$r['parameter']][] = floatval($r['value']);
}

$forecasts = [];
foreach ($byParam as $param => $values) {
    if (count($values) < 2) continue;
    
    $n = count($values);
    $sumX = ($n * ($n - 1)) / 2;
    $sumX2 = ($n * ($n - 1) * (2 * $n - 1)) / 6;
    $sumY = array_sum($values);
    $sumXY = 0;
    for ($i = 0; $i < $n; $i++) $sumXY += $i * $values[$i];
    
    $denom = $n * $sumX2 - $sumX * $sumX;
    $slope = $denom != 0 ? ($n * $sumXY - $sumX * $sumY) / $denom : 0;
    $intercept = ($sumY - $slope * $sumX) / $n;
    $lastValue = end($values);
    $stdDev = sqrt(array_sum(array_map(fn($v) => pow($v - ($sumY/$n), 2), $values)) / $n);
    
    $paramForecasts = [];
    for ($h = 1; $h <= $hours; $h++) {
        $predicted = max(0, $intercept + $slope * ($n - 1 + $h));
        $confidence = $stdDev * 1.96;
        $paramForecasts[] = [
            'hour' => $h,
            'datetime' => date('Y-m-d H:i', strtotime("+{$h} hours")),
            'predicted' => round($predicted, 2),
            'confidence_low' => round(max(0, $predicted - $confidence), 2),
            'confidence_high' => round($predicted + $confidence, 2)
        ];
    }
    $forecasts[$param] = $paramForecasts;
}

// Generate summary for 24/48/72h
$summaries = [];
foreach ([24, 48, 72] as $horizon) {
    if ($horizon > $hours) continue;
    $summaries[$horizon] = [];
    foreach ($forecasts as $param => $pf) {
        $horizonData = array_filter($pf, fn($f) => $f['hour'] <= $horizon);
        $values = array_column($horizonData, 'predicted');
        $summaries[$horizon][$param] = [
            'avg' => round(array_sum($values) / max(1, count($values)), 2),
            'max' => round(max($values), 2),
            'min' => round(min($values), 2),
            'trend' => $values[array_key_last($values)] > $values[0] ? 'increasing' : 'decreasing'
        ];
    }
}

jsonResponse([
    'success' => true,
    'station' => $station,
    'forecasts' => $forecasts,
    'summaries' => $summaries,
    'generated_at' => date('Y-m-d H:i:s')
]);
