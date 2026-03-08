<?php
require_once __DIR__ . '/../config/db.php';
corsHeaders();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['error' => 'Method not allowed'], 405);
}

$data = json_decode(file_get_contents('php://input'), true) ?: $_POST;
$message = trim($data['message'] ?? '');
$sessionId = $data['session_id'] ?? session_id();

if (!$message) {
    jsonResponse(['error' => 'Message is required'], 400);
}

$response = getAIResponse($message);

// Store conversation
$db = getDB();
$userId = isset($data['user_id']) ? intval($data['user_id']) : null;
$stmt = $db->prepare("INSERT INTO ai_conversations (user_id, session_id, message, response) VALUES (?, ?, ?, ?)");
$stmt->bind_param('isss', $userId, $sessionId, $message, $response);
$stmt->execute();

jsonResponse(['success' => true, 'response' => $response, 'timestamp' => date('Y-m-d H:i:s')]);

function getAIResponse($message) {
    $msg = strtolower($message);
    
    // AQI related
    if (preg_match('/aqi|air quality|pm2\.5|pm10|particulate/i', $message)) {
        if (preg_match('/good|safe|normal/i', $message)) {
            return "✅ **Good Air Quality**: AQI 0-50 (Green zone) indicates excellent air quality. No health risks. All outdoor activities are safe. PM2.5 should be below 12 µg/m³ and PM10 below 54 µg/m³.";
        } elseif (preg_match('/critical|dangerous|bad|hazardous/i', $message)) {
            return "🚨 **Hazardous AQI Alert**: AQI above 300 is considered hazardous. Everyone should avoid outdoor activity. Recommended actions:\n1. Close all windows and doors\n2. Use air purifiers indoors\n3. Wear N95 masks if going outside\n4. Issue public health advisory immediately\n5. Identify and shut down major emission sources";
        }
        return "📊 **AQI Information**: Air Quality Index (AQI) ranges:\n- 🟢 0-50: Good\n- 🟡 51-100: Moderate\n- 🟠 101-150: Unhealthy for Sensitive Groups\n- 🔴 151-200: Unhealthy\n- 🟣 201-300: Very Unhealthy\n- ⚫ 301+: Hazardous\n\nCurrent Delhi AQI is in the **Unhealthy** range (198). Immediate source control measures recommended.";
    }
    
    // Water quality
    if (preg_match('/water|bod|do|dissolved oxygen|ph|turbidity|effluent/i', $message)) {
        return "💧 **Water Quality Analysis**:\n- **BOD (Biochemical Oxygen Demand)**: Safe limit ≤ 30 mg/L. High BOD indicates organic pollution.\n- **DO (Dissolved Oxygen)**: Should be ≥ 5 mg/L for aquatic life. Below 3 mg/L is critical.\n- **pH**: Acceptable range 6.5-8.5. Extreme values indicate chemical pollution.\n\n**Recommended Actions**: Industries with BOD > 50 mg/L should install effluent treatment plants (ETPs) immediately.";
    }
    
    // Noise pollution
    if (preg_match('/noise|decibel|db|sound level|leq/i', $message)) {
        return "🔊 **Noise Pollution Standards**:\n- **Residential**: Day 55 dB / Night 45 dB\n- **Commercial**: Day 65 dB / Night 55 dB\n- **Industrial**: Day 75 dB / Night 70 dB\n- **Silence Zone**: Day 50 dB / Night 40 dB\n\nRecorded levels above 85 dB cause hearing damage. Issue notices to violating industries and recommend acoustic barriers.";
    }
    
    // Compliance
    if (preg_match('/compliance|violat|penalty|fine|regulation|pcb|standard/i', $message)) {
        return "⚖️ **Compliance & Regulatory Framework**:\n- Industries must submit monthly compliance reports to CPCB\n- Non-compliant industries face closure orders under Environment Protection Act 1986\n- Penalties range from ₹1 Lakh to ₹5 Crore based on violation severity\n- Three consecutive violations trigger automatic license suspension\n\n**Current Status**: 2 industries (Reliance Petrochem, ACC Chemicals) are marked non-compliant and require immediate action.";
    }
    
    // Emission reduction
    if (preg_match('/reduc|improve|solution|fix|mitigat|control/i', $message)) {
        return "🌱 **Emission Reduction Strategies**:\n\n**Short-term (0-3 months)**:\n1. Install bag filters and electrostatic precipitators for PM control\n2. Switch to low-sulfur fuels to reduce SO2\n3. Optimize combustion processes to reduce NOx\n\n**Medium-term (3-12 months)**:\n1. Install SCR (Selective Catalytic Reduction) for NOx\n2. Deploy online continuous emission monitoring systems (OCEMS)\n3. Implement ETP upgrades for water treatment\n\n**Long-term**:\n1. Transition to renewable energy sources\n2. Adopt green manufacturing processes\n3. ISO 14001 environmental management certification";
    }
    
    // Risk analysis
    if (preg_match('/risk|health|impact|effect|danger|hazard/i', $message)) {
        return "⚠️ **Environmental Risk Analysis**:\n\n**High Risk Zones Identified**:\n1. 🔴 Delhi - Critical AQI (198) - Respiratory health risk for 2.1M residents\n2. 🟠 Mumbai Coast - High BOD (45.2 mg/L) - Marine ecosystem damage\n3. 🟠 Pune Industrial - Noise 95 dB - Occupational hearing risk\n\n**Health Impact Assessment**:\n- Current PM2.5 levels associated with 15-20% increased respiratory hospital admissions\n- Long-term exposure to AQI > 150 reduces life expectancy by 3-5 years\n- Recommend immediate public health advisory for Delhi NCR";
    }
    
    // Forecasting query
    if (preg_match('/forecast|predict|tomorrow|next|future|48|72|24 hour/i', $message)) {
        return "📈 **Pollution Forecast Analysis**:\n\nBased on current trends and meteorological data:\n- **Next 24 hours**: AQI expected to remain in 180-210 range due to low wind speeds\n- **Next 48 hours**: Slight improvement to 150-170 if wind patterns shift NW\n- **Next 72 hours**: Moderate improvement expected with incoming weather system\n\n**Recommendation**: Issue health advisory for the next 24-48 hours. Alert hospitals to increase capacity for respiratory cases.";
    }
    
    // Stations
    if (preg_match('/station|monitor|sensor|device/i', $message)) {
        return "📡 **Monitoring Network Status**:\n\n**Active Stations**: 8/10 operational\n- Delhi Air Station 1: 🔴 Critical - PM2.5 at 145 µg/m³\n- Mumbai Water Monitor: 🟠 Warning - BOD at 45 mg/L\n- Chennai Air Station: 🟡 Moderate - AQI 85\n- Bangalore Tech Park: 🟢 Good - AQI 55\n- Ahmedabad Noise Station: 🔧 Under Maintenance\n\n**Recommendation**: Prioritize maintenance of Kolkata River Monitor showing sensor drift anomalies.";
    }
    
    // Default response
    $responses = [
        "🤖 **PrithviNet AI Assistant**: I can help you with:\n- Air quality (AQI, PM2.5, PM10, SO2, NOx)\n- Water quality (BOD, DO, pH, turbidity)\n- Noise pollution standards\n- Industry compliance queries\n- Emission reduction strategies\n- Risk analysis and health impacts\n- Pollution forecasting\n\nPlease rephrase your question with specific environmental parameters for detailed analysis.",
        "📋 I'm trained on Indian environmental regulations (EPA 1986, CPCB standards). Try asking about:\n- 'What are safe PM2.5 limits?'\n- 'Industry compliance requirements'\n- 'How to reduce BOD levels?'\n- 'Risk analysis for Delhi AQI'\n- '72-hour pollution forecast'",
    ];
    return $responses[array_rand($responses)];
}
