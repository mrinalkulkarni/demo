-- PrithviNet Database Schema
-- Run this in phpMyAdmin or MySQL CLI

CREATE DATABASE IF NOT EXISTS prithvinet CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE prithvinet;

-- Users table
CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(150) UNIQUE NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('super_admin','regional_officer','monitoring_team','industry_user','citizen') DEFAULT 'citizen',
    region VARCHAR(100),
    phone VARCHAR(20),
    is_active TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Monitoring stations
CREATE TABLE IF NOT EXISTS monitoring_stations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    type ENUM('air','water','noise') NOT NULL,
    region VARCHAR(100) NOT NULL,
    lat DECIMAL(10,7) NOT NULL,
    lng DECIMAL(10,7) NOT NULL,
    status ENUM('active','inactive','maintenance') DEFAULT 'active',
    installed_at DATE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Pollution readings
CREATE TABLE IF NOT EXISTS pollution_readings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    station_id INT NOT NULL,
    type ENUM('air','water','noise') NOT NULL,
    parameter VARCHAR(50) NOT NULL,
    value DECIMAL(10,3) NOT NULL,
    unit VARCHAR(20) NOT NULL,
    aqi_equivalent INT,
    status ENUM('normal','warning','critical') DEFAULT 'normal',
    recorded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    submitted_by INT,
    FOREIGN KEY (station_id) REFERENCES monitoring_stations(id) ON DELETE CASCADE,
    FOREIGN KEY (submitted_by) REFERENCES users(id) ON DELETE SET NULL
);

-- Industries
CREATE TABLE IF NOT EXISTS industries (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    type VARCHAR(100) NOT NULL,
    region VARCHAR(100) NOT NULL,
    lat DECIMAL(10,7),
    lng DECIMAL(10,7),
    contact_name VARCHAR(100),
    contact_email VARCHAR(150),
    contact_phone VARCHAR(20),
    registration_number VARCHAR(50) UNIQUE,
    compliance_status ENUM('compliant','non-compliant','under_review','pending') DEFAULT 'pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Compliance reports
CREATE TABLE IF NOT EXISTS compliance_reports (
    id INT AUTO_INCREMENT PRIMARY KEY,
    industry_id INT NOT NULL,
    report_date DATE NOT NULL,
    aqi_value DECIMAL(6,2),
    water_bod DECIMAL(6,2),
    water_do DECIMAL(6,2),
    noise_db DECIMAL(6,2),
    so2_level DECIMAL(6,2),
    nox_level DECIMAL(6,2),
    pm25_level DECIMAL(6,2),
    pm10_level DECIMAL(6,2),
    status ENUM('compliant','non-compliant','under_review') DEFAULT 'under_review',
    remarks TEXT,
    submitted_by INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (industry_id) REFERENCES industries(id) ON DELETE CASCADE,
    FOREIGN KEY (submitted_by) REFERENCES users(id) ON DELETE SET NULL
);

-- Alerts
CREATE TABLE IF NOT EXISTS alerts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    type ENUM('air','water','noise','compliance','system') NOT NULL,
    title VARCHAR(200) NOT NULL,
    message TEXT NOT NULL,
    severity ENUM('low','medium','high','critical') DEFAULT 'medium',
    station_id INT,
    industry_id INT,
    is_read TINYINT(1) DEFAULT 0,
    is_acknowledged TINYINT(1) DEFAULT 0,
    acknowledged_by INT,
    escalation_level INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (station_id) REFERENCES monitoring_stations(id) ON DELETE SET NULL,
    FOREIGN KEY (industry_id) REFERENCES industries(id) ON DELETE SET NULL
);

-- AI conversations
CREATE TABLE IF NOT EXISTS ai_conversations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT,
    session_id VARCHAR(100),
    message TEXT NOT NULL,
    response TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
);

-- Forecasting data (cached predictions)
CREATE TABLE IF NOT EXISTS forecasts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    station_id INT NOT NULL,
    type ENUM('air','water','noise') NOT NULL,
    forecast_hour INT NOT NULL,
    predicted_value DECIMAL(10,3),
    confidence_low DECIMAL(10,3),
    confidence_high DECIMAL(10,3),
    generated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (station_id) REFERENCES monitoring_stations(id) ON DELETE CASCADE
);

-- =============================================
-- SEED DATA
-- =============================================

-- Users (passwords are all "password123" hashed)
INSERT INTO users (name, email, password_hash, role, region) VALUES
('Super Admin', 'admin@prithvinet.gov.in', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'super_admin', 'National'),
('Rajesh Kumar', 'rajesh@prithvinet.gov.in', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'regional_officer', 'Maharashtra'),
('Priya Singh', 'priya@prithvinet.gov.in', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'monitoring_team', 'Delhi'),
('Anand Industries', 'anand@industry.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'industry_user', 'Gujarat'),
('Citizen User', 'citizen@gmail.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'citizen', 'Mumbai');

-- Monitoring Stations
INSERT INTO monitoring_stations (name, type, region, lat, lng, status, installed_at) VALUES
('Delhi Air Station 1', 'air', 'Delhi', 28.6139, 77.2090, 'active', '2022-01-15'),
('Mumbai Sea Water Monitor', 'water', 'Mumbai', 18.9388, 72.8354, 'active', '2022-03-10'),
('Pune Industrial Noise', 'noise', 'Pune', 18.5204, 73.8567, 'active', '2022-06-20'),
('Chennai Air Monitor 2', 'air', 'Chennai', 13.0827, 80.2707, 'active', '2022-04-05'),
('Kolkata River Monitor', 'water', 'Kolkata', 22.5726, 88.3639, 'warning', '2021-11-12'),
('Bangalore Tech Park Air', 'air', 'Bangalore', 12.9716, 77.5946, 'active', '2023-01-08'),
('Hyderabad Lake Water', 'water', 'Hyderabad', 17.3850, 78.4867, 'active', '2022-08-14'),
('Ahmedabad Noise Station', 'noise', 'Ahmedabad', 23.0225, 72.5714, 'maintenance', '2021-09-30'),
('Jaipur Air Monitor', 'air', 'Jaipur', 26.9124, 75.7873, 'active', '2023-02-22'),
('Lucknow River Station', 'water', 'Lucknow', 26.8467, 80.9462, 'active', '2022-12-01');

-- Industries
INSERT INTO industries (name, type, region, lat, lng, contact_name, contact_email, registration_number, compliance_status) VALUES
('Tata Steel Plant', 'Steel Manufacturing', 'Jharkhand', 22.8046, 86.2029, 'Ravi Sharma', 'ravi@tatasteel.com', 'IND001', 'compliant'),
('Reliance Petrochem', 'Petrochemical', 'Gujarat', 22.3072, 73.1812, 'Anita Patel', 'anita@reliance.com', 'IND002', 'non-compliant'),
('NTPC Power Plant', 'Power Generation', 'Uttar Pradesh', 25.5941, 85.1376, 'Mohan Das', 'mohan@ntpc.com', 'IND003', 'compliant'),
('Birla Cement Works', 'Cement', 'Rajasthan', 27.0238, 74.2179, 'Sunita Rao', 'sunita@birla.com', 'IND004', 'under_review'),
('ACC Chemicals Ltd', 'Chemical Industry', 'Maharashtra', 19.0760, 72.8777, 'Deepak Verma', 'deepak@acc.com', 'IND005', 'non-compliant'),
('SAIL Iron Factory', 'Iron & Steel', 'West Bengal', 22.9868, 87.8550, 'Kavita Mishra', 'kavita@sail.com', 'IND006', 'compliant'),
('Hindalco Aluminium', 'Aluminium Smelting', 'Odisha', 20.3974, 85.8402, 'Sanjay Kumar', 'sanjay@hindalco.com', 'IND007', 'compliant'),
('Nagarjuna Fertilizers', 'Fertilizer', 'Andhra Pradesh', 16.3067, 80.4365, 'Padma Reddy', 'padma@nagarjuna.com', 'IND008', 'under_review');

-- Pollution Readings (last 30 days simulation)
INSERT INTO pollution_readings (station_id, type, parameter, value, unit, aqi_equivalent, status, recorded_at) VALUES
(1, 'air', 'PM2.5', 145.6, 'µg/m³', 198, 'critical', NOW() - INTERVAL 1 HOUR),
(1, 'air', 'PM10', 210.3, 'µg/m³', 165, 'warning', NOW() - INTERVAL 2 HOUR),
(1, 'air', 'NO2', 89.4, 'µg/m³', 120, 'warning', NOW() - INTERVAL 3 HOUR),
(2, 'water', 'BOD', 45.2, 'mg/L', NULL, 'critical', NOW() - INTERVAL 1 HOUR),
(2, 'water', 'DO', 3.1, 'mg/L', NULL, 'warning', NOW() - INTERVAL 2 HOUR),
(2, 'water', 'pH', 7.8, 'pH', NULL, 'normal', NOW() - INTERVAL 3 HOUR),
(3, 'noise', 'Leq', 78.5, 'dB', NULL, 'warning', NOW() - INTERVAL 1 HOUR),
(3, 'noise', 'Lmax', 95.2, 'dB', NULL, 'critical', NOW() - INTERVAL 2 HOUR),
(4, 'air', 'PM2.5', 62.3, 'µg/m³', 85, 'warning', NOW() - INTERVAL 1 HOUR),
(4, 'air', 'SO2', 22.1, 'µg/m³', 45, 'normal', NOW() - INTERVAL 2 HOUR),
(5, 'water', 'BOD', 12.6, 'mg/L', NULL, 'normal', NOW() - INTERVAL 1 HOUR),
(6, 'air', 'PM2.5', 38.9, 'µg/m³', 55, 'normal', NOW() - INTERVAL 1 HOUR),
(7, 'water', 'pH', 8.2, 'pH', NULL, 'normal', NOW() - INTERVAL 1 HOUR),
(9, 'air', 'PM2.5', 95.4, 'µg/m³', 135, 'warning', NOW() - INTERVAL 1 HOUR),
(10, 'water', 'DO', 5.8, 'mg/L', NULL, 'normal', NOW() - INTERVAL 1 HOUR);

-- Alerts
INSERT INTO alerts (type, title, message, severity, station_id, industry_id, is_read) VALUES
('air', 'Critical AQI at Delhi Station 1', 'PM2.5 levels reached 145.6 µg/m³ — AQI 198. Immediate action required.', 'critical', 1, NULL, 0),
('water', 'High BOD Detected', 'Mumbai Sea Water Monitor shows BOD at 45.2 mg/L, exceeding safe limit of 30 mg/L.', 'high', 2, NULL, 0),
('noise', 'Noise Level Exceeded', 'Pune Industrial Noise station recorded Lmax 95.2 dB exceeding limit of 85 dB.', 'high', 3, NULL, 1),
('compliance', 'Non-Compliance: Reliance Petrochem', 'Reliance Petrochem has exceeded emission limits for 3 consecutive months.', 'critical', NULL, 2, 0),
('compliance', 'Non-Compliance: ACC Chemicals Ltd', 'ACC Chemicals Ltd failed to submit monthly compliance report.', 'medium', NULL, 5, 0),
('air', 'AQI Warning at Jaipur', 'PM2.5 at 95.4 µg/m³ — AQI 135. Sensitive groups should limit outdoor activity.', 'medium', 9, NULL, 1),
('system', 'Maintenance Scheduled', 'Ahmedabad Noise Station scheduled for maintenance on 10 March 2026.', 'low', 8, NULL, 1),
('air', 'NO2 Spike at Delhi', 'NO2 levels at 89.4 µg/m³ at Delhi Air Station 1, approaching critical threshold.', 'high', 1, NULL, 0);

-- Compliance Reports
INSERT INTO compliance_reports (industry_id, report_date, aqi_value, water_bod, water_do, noise_db, so2_level, nox_level, pm25_level, pm10_level, status, remarks) VALUES
(1, '2026-02-28', 85.2, 18.5, 6.2, 65.3, 12.1, 45.2, 48.3, 89.2, 'compliant', 'All parameters within limits'),
(2, '2026-02-28', 210.5, 52.3, 2.8, 92.1, 45.6, 120.3, 185.4, 310.2, 'non-compliant', 'Multiple parameters exceeded limits. Notice issued.'),
(3, '2026-02-28', 68.4, 15.2, 7.1, 58.6, 8.9, 38.4, 35.2, 72.1, 'compliant', 'Satisfactory compliance maintained'),
(4, '2026-02-28', 122.3, 28.9, 4.5, 74.2, 22.4, 68.9, 98.6, 178.3, 'under_review', 'Awaiting third-party verification'),
(5, '2026-02-28', 178.9, 48.6, 3.1, 88.4, 38.2, 96.1, 152.4, 268.7, 'non-compliant', 'Cease and desist notice pending'),
(6, '2026-02-28', 72.1, 16.8, 6.8, 61.2, 9.8, 42.1, 38.9, 76.4, 'compliant', 'Well within compliance parameters');
