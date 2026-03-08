<?php
/**
 * PrithviNet – Database Setup Script
 * Visit: http://localhost/PRITHVINET/setup.php to initialize the database
 */

error_reporting(E_ALL);
ini_set('display_errors', 0);

$output = [];
$errors = [];
$success = false;

try {
    // Connect without specifying database first
    $conn = @new mysqli('localhost', 'root', '');
    if ($conn->connect_error) {
        throw new Exception("MySQL connection failed: " . $conn->connect_error . ". Make sure XAMPP MySQL service is running.");
    }
    $output[] = "✅ Connected to MySQL successfully";

    // Create database
    if (!$conn->query("CREATE DATABASE IF NOT EXISTS `prithvinet` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci")) {
        throw new Exception("Could not create database: " . $conn->error);
    }
    if (!$conn->select_db('prithvinet')) {
        throw new Exception("Could not select database: " . $conn->error);
    }
    $output[] = "✅ Database 'prithvinet' created/selected";

    // Disable FK checks for safe operations
    $conn->query("SET FOREIGN_KEY_CHECKS = 0");

    // Create tables inline (no external file dependency)
    $realHash = password_hash('password123', PASSWORD_DEFAULT);

    $sqls = [
        "CREATE TABLE IF NOT EXISTS users (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(100) NOT NULL,
            email VARCHAR(150) UNIQUE NOT NULL,
            password_hash VARCHAR(255) NOT NULL,
            role ENUM('super_admin','regional_officer','monitoring_team','industry_user','citizen') NOT NULL,
            region VARCHAR(100),
            organization VARCHAR(150),
            phone VARCHAR(20),
            is_active TINYINT(1) DEFAULT 1,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB",

        "CREATE TABLE IF NOT EXISTS monitoring_stations (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(150) NOT NULL,
            type ENUM('air','water','noise') NOT NULL,
            region VARCHAR(100) NOT NULL,
            lat DECIMAL(10,6) NOT NULL,
            lng DECIMAL(10,6) NOT NULL,
            status ENUM('active','inactive','maintenance','warning','critical') DEFAULT 'active',
            installed_at DATE,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB",

        "CREATE TABLE IF NOT EXISTS pollution_readings (
            id INT AUTO_INCREMENT PRIMARY KEY,
            station_id INT NOT NULL,
            type ENUM('air','water','noise') NOT NULL,
            parameter VARCHAR(50) NOT NULL,
            value DECIMAL(10,3) NOT NULL,
            unit VARCHAR(20) NOT NULL,
            status ENUM('normal','warning','critical') DEFAULT 'normal',
            aqi_value DECIMAL(8,2) DEFAULT NULL,
            submitted_by INT,
            recorded_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (station_id) REFERENCES monitoring_stations(id) ON DELETE CASCADE
        ) ENGINE=InnoDB",

        "CREATE TABLE IF NOT EXISTS industries (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(150) NOT NULL,
            type VARCHAR(100) NOT NULL,
            region VARCHAR(100) NOT NULL,
            registration_number VARCHAR(80) UNIQUE NOT NULL,
            address TEXT,
            lat DECIMAL(10,6),
            lng DECIMAL(10,6),
            contact_person VARCHAR(100),
            contact_email VARCHAR(150),
            compliance_status ENUM('compliant','non-compliant','under_review','pending') DEFAULT 'pending',
            last_report_date DATE,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB",

        "CREATE TABLE IF NOT EXISTS compliance_reports (
            id INT AUTO_INCREMENT PRIMARY KEY,
            industry_id INT NOT NULL,
            report_date DATE NOT NULL,
            aqi_value DECIMAL(8,2),
            pm25_level DECIMAL(8,2),
            pm10_level DECIMAL(8,2),
            nox_level DECIMAL(8,2),
            water_bod DECIMAL(8,2),
            water_do DECIMAL(8,2),
            noise_db DECIMAL(8,2),
            status ENUM('compliant','non-compliant','under_review','pending') DEFAULT 'pending',
            remarks TEXT,
            submitted_by INT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (industry_id) REFERENCES industries(id) ON DELETE CASCADE
        ) ENGINE=InnoDB",

        "CREATE TABLE IF NOT EXISTS alerts (
            id INT AUTO_INCREMENT PRIMARY KEY,
            type ENUM('air','water','noise','compliance','system') NOT NULL,
            title VARCHAR(200) NOT NULL,
            message TEXT NOT NULL,
            severity ENUM('low','medium','high','critical') DEFAULT 'medium',
            station_id INT DEFAULT NULL,
            industry_id INT DEFAULT NULL,
            industry_name VARCHAR(150) DEFAULT NULL,
            station_name VARCHAR(150) DEFAULT NULL,
            is_read TINYINT(1) DEFAULT 0,
            is_acknowledged TINYINT(1) DEFAULT 0,
            acknowledged_by INT DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (station_id) REFERENCES monitoring_stations(id) ON DELETE SET NULL
        ) ENGINE=InnoDB",

        "CREATE TABLE IF NOT EXISTS ai_conversations (
            id INT AUTO_INCREMENT PRIMARY KEY,
            session_id VARCHAR(100) NOT NULL,
            user_id INT,
            message TEXT NOT NULL,
            response TEXT NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB",

        "CREATE TABLE IF NOT EXISTS forecasts (
            id INT AUTO_INCREMENT PRIMARY KEY,
            station_id INT NOT NULL,
            parameter VARCHAR(50) NOT NULL,
            forecast_time DATETIME NOT NULL,
            predicted_value DECIMAL(10,3) NOT NULL,
            confidence_low DECIMAL(10,3),
            confidence_high DECIMAL(10,3),
            model_used VARCHAR(50) DEFAULT 'linear_regression',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (station_id) REFERENCES monitoring_stations(id) ON DELETE CASCADE
        ) ENGINE=InnoDB",
    ];

    foreach ($sqls as $sql) {
        if (!$conn->query($sql)) throw new Exception("Table creation failed: " . $conn->error);
    }
    $output[] = "✅ All 8 tables created (skipped existing)";

    // Truncate all tables to allow clean re-seeding (FK-safe order)
    $truncateOrder = ['ai_conversations','forecasts','compliance_reports','alerts','pollution_readings','monitoring_stations','industries','users'];
    foreach ($truncateOrder as $t) { $conn->query("TRUNCATE TABLE `$t`"); }
    $conn->query("SET FOREIGN_KEY_CHECKS = 1");
    $output[] = "✅ Cleared existing seed data for fresh import";

    // Seed users
    $users = [
        ['Admin User', 'admin@prithvinet.gov.in', 'super_admin', 'National'],
        ['Rajesh Kumar', 'rajesh@prithvinet.gov.in', 'regional_officer', 'Delhi'],
        ['Priya Sharma', 'priya@prithvinet.gov.in', 'monitoring_team', 'Mumbai'],
        ['Anand Mehta', 'anand@industry.com', 'industry_user', 'Gujarat'],
        ['Citizen User', 'citizen@gmail.com', 'citizen', 'Bangalore'],
        ['Sunita Rao', 'sunita@prithvinet.gov.in', 'regional_officer', 'Chennai'],
    ];
    $stmt = $conn->prepare("INSERT INTO users (name, email, password_hash, role, region) VALUES (?, ?, ?, ?, ?)");
    foreach ($users as $u) {
        $stmt->bind_param('sssss', $u[0], $u[1], $realHash, $u[2], $u[3]);
        $stmt->execute();
    }
    $output[] = "✅ Seeded " . count($users) . " demo users";

    // Seed monitoring stations
    $stations = [
        ['Delhi Air Station 1', 'air', 'Delhi', 28.6139, 77.2090, 'active'],
        ['Mumbai Sea Water Monitor', 'water', 'Mumbai', 18.9388, 72.8354, 'active'],
        ['Pune Industrial Noise', 'noise', 'Pune', 18.5204, 73.8567, 'active'],
        ['Chennai Air Monitor', 'air', 'Chennai', 13.0827, 80.2707, 'warning'],
        ['Kolkata River Monitor', 'water', 'Kolkata', 22.5726, 88.3639, 'active'],
        ['Bangalore Air Station', 'air', 'Bangalore', 12.9716, 77.5946, 'active'],
        ['Hyderabad Lake Monitor', 'water', 'Hyderabad', 17.3850, 78.4867, 'active'],
        ['Ahmedabad Noise Station', 'noise', 'Ahmedabad', 23.0225, 72.5714, 'active'],
        ['Jaipur Air Monitor', 'air', 'Jaipur', 26.9124, 75.7873, 'active'],
        ['Lucknow River Station', 'water', 'Lucknow', 26.8467, 80.9462, 'maintenance'],
    ];
    $stmt = $conn->prepare("INSERT INTO monitoring_stations (name, type, region, lat, lng, status, installed_at) VALUES (?, ?, ?, ?, ?, ?, '2024-01-15')");
    foreach ($stations as $s) {
        $stmt->bind_param('sssdds', $s[0], $s[1], $s[2], $s[3], $s[4], $s[5]);
        $stmt->execute();
    }
    $output[] = "✅ Seeded 10 monitoring stations";

    // Seed industries
    $industries = [
        ['Tata Steel Plant', 'Steel Manufacturing', 'Jharkhand', 'IND001', 22.8046, 86.2029, 'compliant'],
        ['Reliance Petrochem', 'Petrochemical', 'Gujarat', 'IND002', 22.3072, 73.1812, 'non-compliant'],
        ['NTPC Power Plant', 'Power Generation', 'Uttar Pradesh', 'IND003', 25.5941, 85.1376, 'compliant'],
        ['Birla Cement Works', 'Cement', 'Rajasthan', 'IND004', 27.0238, 74.2179, 'under_review'],
        ['ACC Chemicals Ltd', 'Chemical Industry', 'Maharashtra', 'IND005', 19.0760, 72.8777, 'non-compliant'],
        ['SAIL Iron Factory', 'Iron & Steel', 'West Bengal', 'IND006', 22.9868, 87.8550, 'compliant'],
        ['Hindalco Aluminium', 'Aluminium', 'Odisha', 'IND007', 20.3974, 85.8402, 'compliant'],
        ['Nagarjuna Fertilizers', 'Fertilizer', 'Andhra Pradesh', 'IND008', 16.3067, 80.4365, 'under_review'],
    ];
    $stmt = $conn->prepare("INSERT INTO industries (name, type, region, registration_number, lat, lng, compliance_status, last_report_date) VALUES (?, ?, ?, ?, ?, ?, ?, '2026-02-28')");
    foreach ($industries as $i) {
        $stmt->bind_param('ssssdds', $i[0], $i[1], $i[2], $i[3], $i[4], $i[5], $i[6]);
        $stmt->execute();
    }
    $output[] = "✅ Seeded 8 industries";

    // Seed pollution readings (last 7 days, hourly)
    $now = time();
    $stmt = $conn->prepare("INSERT INTO pollution_readings (station_id, type, parameter, value, unit, status, aqi_value, recorded_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
    $count = 0;
    $airType = 'air'; $airParam = 'PM2.5'; $airUnit = 'µg/m³'; $airStId = 1;
    $watType = 'water'; $watParam = 'BOD'; $watUnit = 'mg/L'; $watStId = 2; $zero = 0.0;
    for ($h = 0; $h < 168; $h++) { // 7 days
        $ts = date('Y-m-d H:i:s', $now - (168-$h)*3600);
        // Air - station 1
        $pm25   = round(40 + sin($h/12)*30 + mt_rand(0,60), 2);
        $aqi    = round($pm25 * 1.4, 2);
        $status = $aqi > 150 ? 'critical' : ($aqi > 100 ? 'warning' : 'normal');
        $stmt->bind_param('issdssds', $airStId, $airType, $airParam, $pm25, $airUnit, $status, $aqi, $ts);
        $stmt->execute(); $count++;
        // Water - station 2
        $bod     = round(15 + sin($h/24)*20 + mt_rand(0,20), 2);
        $wStatus = $bod > 30 ? 'critical' : ($bod > 20 ? 'warning' : 'normal');
        $stmt->bind_param('issdssds', $watStId, $watType, $watParam, $bod, $watUnit, $wStatus, $zero, $ts);
        $stmt->execute(); $count++;
    }
    $output[] = "✅ Seeded $count pollution readings (7 days hourly)";

    // Seed alerts (using safe direct queries)
    $alertData = [
        ['air',        'Critical AQI – Delhi Station 1',        'PM2.5 at 145.6 µg/m³, AQI 198. Immediate action required.',                    'critical', 1,    null, 'Delhi Air Station 1',    null,                  0, 0],
        ['water',      'High BOD – Mumbai Coast',               'BOD at 45.2 mg/L, exceeds safe limit of 30 mg/L.',                             'high',     2,    null, 'Mumbai Sea Water Monitor', null,                 0, 0],
        ['noise',      'Noise Level Exceeded – Pune',           'Lmax 95.2 dB, exceeds 85 dB industrial limit.',                                'high',     3,    null, 'Pune Industrial Noise',   null,                  1, 1],
        ['compliance', 'Non-Compliance: Reliance Petrochem',    'Exceeded emission limits for 3 consecutive months.',                           'critical', null, 2,   null,                      'Reliance Petrochem',  0, 0],
        ['compliance', 'Non-Compliance: ACC Chemicals Ltd',     'Failed to submit monthly compliance report.',                                   'medium',   null, 5,   null,                      'ACC Chemicals Ltd',   0, 0],
        ['air',        'AQI Warning – Jaipur',                  'PM2.5 95.4 µg/m³, AQI 135. Sensitive groups should reduce outdoor activity.',  'medium',   9,    null, 'Jaipur Air Monitor',      null,                  1, 0],
        ['system',     'Maintenance Scheduled',                 'Lucknow River Station maintenance on 10 March 2026.',                           'low',      null, null, null,                      null,                  1, 1],
    ];
    foreach ($alertData as $a) {
        $type    = $conn->real_escape_string($a[0]);
        $title   = $conn->real_escape_string($a[1]);
        $msg     = $conn->real_escape_string($a[2]);
        $sev     = $conn->real_escape_string($a[3]);
        $stId    = $a[4] !== null ? (int)$a[4] : 'NULL';
        $indId   = $a[5] !== null ? (int)$a[5] : 'NULL';
        $stName  = $a[6] !== null ? "'" . $conn->real_escape_string($a[6]) . "'" : 'NULL';
        $indName = $a[7] !== null ? "'" . $conn->real_escape_string($a[7]) . "'" : 'NULL';
        $read    = (int)$a[8];
        $ack     = (int)$a[9];
        $conn->query("INSERT INTO alerts (type,title,message,severity,station_id,industry_id,station_name,industry_name,is_read,is_acknowledged) VALUES ('$type','$title','$msg','$sev',$stId,$indId,$stName,$indName,$read,$ack)");
    }
    $output[] = "✅ Seeded " . count($alertData) . " alerts";

    // Seed compliance reports
    $reports = [
        [1, '2026-02-28', 85.2, 48.3, 78.1, 32.4, 18.5, 6.8, 65.3, 'compliant'],
        [2, '2026-02-28', 210.5, 185.4, 142.8, 89.5, 52.3, 3.2, 92.1, 'non-compliant'],
        [3, '2026-02-28', 68.4, 35.2, 62.1, 28.9, 15.2, 7.1, 58.6, 'compliant'],
        [4, '2026-02-28', 122.3, 98.6, 88.4, 49.2, 28.9, 5.8, 74.2, 'under_review'],
        [5, '2026-02-28', 178.6, 145.2, 118.3, 72.1, 49.8, 3.8, 88.5, 'non-compliant'],
    ];
    foreach ($reports as $r) {
        $conn->query("INSERT INTO compliance_reports (industry_id, report_date, aqi_value, pm25_level, pm10_level, nox_level, water_bod, water_do, noise_db, status) VALUES ({$r[0]}, '{$r[1]}', {$r[2]}, {$r[3]}, {$r[4]}, {$r[5]}, {$r[6]}, {$r[7]}, {$r[8]}, '{$r[9]}')");
    }
    $output[] = "✅ Seeded 5 compliance reports";

    $conn->close();
    $success = true;

} catch (Throwable $e) {
    $errors[] = "❌ Error: " . $e->getMessage();
    $success = false;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8"/>
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>PrithviNet – Database Setup</title>
  <style>
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family: system-ui, -apple-system, sans-serif; background: #0D1B2A; color: #E8F0FE; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 20px; }
    .card { background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.1); border-radius: 20px; padding: 40px; max-width: 700px; width: 100%; }
    .logo { display: flex; align-items: center; gap: 12px; margin-bottom: 32px; }
    .logo-icon { width: 48px; height: 48px; border-radius: 12px; background: linear-gradient(135deg, #00897B, #4DB6AC); display: flex; align-items: center; justify-content: center; font-size: 1.5rem; }
    .logo h1 { font-size: 1.5rem; } .logo span { font-size: 0.75rem; color: #4DB6AC; display: block; }
    .banner { border-radius: 12px; padding: 20px; margin-bottom: 24px; text-align: center; }
    .success { background: rgba(0,137,123,0.15); border: 1px solid rgba(0,137,123,0.3); }
    .fail { background: rgba(211,47,47,0.15); border: 1px solid rgba(211,47,47,0.3); }
    .log { background: rgba(0,0,0,0.3); border-radius: 12px; padding: 20px; margin-bottom: 20px; }
    .log p { font-size: 0.85rem; padding: 4px 0; border-bottom: 1px solid rgba(255,255,255,0.04); }
    .log p:last-child { border-bottom: none; }
    .err { color: #FF8A80; }
    .creds { background: rgba(0,137,123,0.1); border: 1px solid rgba(0,137,123,0.2); border-radius: 12px; padding: 16px; margin-bottom: 20px; }
    .cred { display: flex; justify-content: space-between; padding: 5px 0; font-size: 0.83rem; border-bottom: 1px solid rgba(255,255,255,0.05); }
    .cred:last-child { border-bottom: none; }
    .cred span { color: #4DB6AC; font-weight: 700; }
    .actions { display: flex; gap: 10px; flex-wrap: wrap; justify-content: center; margin-top: 16px; }
    .btn { padding: 12px 22px; border-radius: 10px; font-weight: 600; text-decoration: none; font-size: 0.88rem; border: none; cursor: pointer; }
    .p-btn { background: #00897B; color: #fff; }
    .p-btn:hover { background: #00695C; }
    .s-btn { background: rgba(255,255,255,0.1); color: #fff; }
    code { background: rgba(0,0,0,0.3); padding: 2px 6px; border-radius: 4px; font-size: 0.82rem; }
  </style>
</head>
<body>
  <div class="card">
    <div class="logo">
      <div class="logo-icon">🌿</div>
      <div><h1>PrithviNet</h1><span>Database Setup</span></div>
    </div>
    
    <?php if ($success): ?>
    <div class="banner success">
      <div style="font-size:2.5rem;margin-bottom:10px">🎉</div>
      <h2 style="color:#4DB6AC;font-size:1.3rem;margin-bottom:6px">Database Ready!</h2>
      <p style="color:rgba(255,255,255,0.7);font-size:0.87rem">PrithviNet is configured with all demo data.</p>
    </div>
    <?php else: ?>
    <div class="banner fail">
      <h2 style="color:#FF5252;font-size:1.2rem;margin-bottom:6px">⚠️ Setup Failed</h2>
      <p style="font-size:0.85rem;color:rgba(255,255,255,0.7)">Ensure XAMPP MySQL is running, then retry.</p>
    </div>
    <?php endif; ?>
    
    <div class="log">
      <p style="color:#4DB6AC;font-weight:600;margin-bottom:8px;font-size:0.78rem;text-transform:uppercase;letter-spacing:0.08em">Setup Log</p>
      <?php foreach ($output as $l): ?><p><?= htmlspecialchars($l) ?></p><?php endforeach; ?>
      <?php foreach ($errors as $e): ?><p class="err"><?= htmlspecialchars($e) ?></p><?php endforeach; ?>
    </div>
    
    <?php if ($success): ?>
    <div class="creds">
      <p style="font-size:0.78rem;color:#4DB6AC;font-weight:700;text-transform:uppercase;letter-spacing:0.08em;margin-bottom:12px">Demo Login Credentials — Password: <code>password123</code></p>
      <div class="cred"><span>👑 Super Admin</span> <code>admin@prithvinet.gov.in</code></div>
      <div class="cred"><span>🏛️ Regional Officer</span> <code>rajesh@prithvinet.gov.in</code></div>
      <div class="cred"><span>🔬 Monitoring Team</span> <code>priya@prithvinet.gov.in</code></div>
      <div class="cred"><span>🏭 Industry User</span> <code>anand@industry.com</code></div>
      <div class="cred"><span>🌱 Citizen</span> <code>citizen@gmail.com</code></div>
    </div>
    <div class="actions">
      <a href="/PRITHVINET/login.html" class="btn p-btn">🚀 Go to Login</a>
      <a href="/PRITHVINET" class="btn s-btn">🏠 Landing Page</a>
      <a href="/PRITHVINET/citizen.html" class="btn s-btn">🌱 Citizen Portal</a>
    </div>
    <?php else: ?>
    <div class="actions">
      <a href="/PRITHVINET/setup.php" class="btn p-btn">↻ Retry Setup</a>
      <a href="/PRITHVINET/citizen.html" class="btn s-btn">🌱 Citizen Portal (no DB needed)</a>
    </div>
    <?php endif; ?>
  </div>
</body>
</html>
