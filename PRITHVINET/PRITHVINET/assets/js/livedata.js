/**
 * PrithviNet – Live Data Module
 * Integrates: WAQI (World Air Quality Index), Open-Meteo (Weather), Browser Geolocation
 *
 * WAQI API: https://aqicn.org/data-platform/token/ (get your free token)
 * Open-Meteo: https://open-meteo.com/ (free, no key needed)
 */

// =============================================================================
// CONFIG — Replace with your own free WAQI token from https://aqicn.org/data-platform/token/
// =============================================================================
const WAQI_TOKEN = 'demo'; // Replace with your token for better rate limits

// =============================================================================
// GEOLOCATION
// =============================================================================
const LiveLocation = {
  _coords: null,
  _listeners: [],

  /** Get user's current position. Returns Promise<{lat, lng, city, country}> */
  async get() {
    if (this._coords) return this._coords;
    return new Promise((resolve, reject) => {
      if (!navigator.geolocation) {
        reject(new Error('Geolocation not supported'));
        return;
      }
      navigator.geolocation.getCurrentPosition(
        async (pos) => {
          const { latitude: lat, longitude: lng } = pos.coords;
          let city = 'Your Location', country = '';
          try {
            // Reverse geocode using Nominatim (free, no key)
            const r = await fetch(`https://nominatim.openstreetmap.org/reverse?lat=${lat}&lon=${lng}&format=json`);
            const d = await r.json();
            city = d.address?.city || d.address?.town || d.address?.village || d.address?.state || 'Your Location';
            country = d.address?.country_code?.toUpperCase() || '';
          } catch(e) {}
          this._coords = { lat, lng, city, country };
          resolve(this._coords);
        },
        (err) => {
          // Fall back to IP-based location
          this._getByIP().then(resolve).catch(reject);
        },
        { timeout: 8000, maximumAge: 300000 }
      );
    });
  },

  /** Fallback: IP-based approximate location */
  async _getByIP() {
    try {
      const r = await fetch('https://ipapi.co/json/');
      const d = await r.json();
      this._coords = { lat: d.latitude, lng: d.longitude, city: d.city, country: d.country_code };
      return this._coords;
    } catch(e) {
      // Final fallback: New Delhi
      this._coords = { lat: 28.6139, lng: 77.2090, city: 'New Delhi', country: 'IN' };
      return this._coords;
    }
  }
};

// =============================================================================
// WAQI — World Air Quality Index API
// =============================================================================
const WAQI = {
  BASE: 'https://api.waqi.info',

  /** Get AQI feed at specific lat/lng */
  async getFeedByGeo(lat, lng) {
    try {
      const r = await fetch(`${this.BASE}/feed/geo:${lat};${lng}/?token=${WAQI_TOKEN}`);
      const d = await r.json();
      return d.status === 'ok' ? d.data : null;
    } catch(e) { return null; }
  },

  /** Get AQI feed for a city name */
  async getFeedByCity(city) {
    try {
      const r = await fetch(`${this.BASE}/feed/${encodeURIComponent(city)}/?token=${WAQI_TOKEN}`);
      const d = await r.json();
      return d.status === 'ok' ? d.data : null;
    } catch(e) { return null; }
  },

  /** Get all stations in a bounding box — returns array of station markers */
  async getStationsInBounds(lat1, lng1, lat2, lng2) {
    try {
      const r = await fetch(`${this.BASE}/map/bounds/?latlng=${lat1},${lng1},${lat2},${lng2}&token=${WAQI_TOKEN}`);
      const d = await r.json();
      return d.status === 'ok' ? d.data : [];
    } catch(e) { return []; }
  },

  /** Get all Indian CPCB monitoring stations (covers 1296+ stations) */
  async getIndiaStations() {
    // India bounding box: SW(6.5, 68.0) to NE(35.5, 97.5)
    return this.getStationsInBounds(6.5, 68.0, 35.5, 97.5);
  },

  /** Get global stations in current map viewport */
  async getGlobalStations(lat1 = -90, lng1 = -180, lat2 = 90, lng2 = 180) {
    return this.getStationsInBounds(lat1, lng1, lat2, lng2);
  },

  /** Search stations by keyword */
  async search(keyword) {
    try {
      const r = await fetch(`${this.BASE}/search/?keyword=${encodeURIComponent(keyword)}&token=${WAQI_TOKEN}`);
      const d = await r.json();
      return d.status === 'ok' ? d.data : [];
    } catch(e) { return []; }
  },

  /** Parse AQI data into a clean object */
  parseData(data) {
    if (!data) return null;
    const iaqi = data.iaqi || {};
    return {
      aqi: data.aqi,
      station: data.city?.name || 'Unknown',
      lat: data.city?.geo?.[0],
      lng: data.city?.geo?.[1],
      time: data.time?.s,
      pm25: iaqi.pm25?.v,
      pm10: iaqi.pm10?.v,
      no2: iaqi.no2?.v,
      so2: iaqi.so2?.v,
      co: iaqi.co?.v,
      o3: iaqi.o3?.v,
      temperature: iaqi.t?.v,
      humidity: iaqi.h?.v,
      wind: iaqi.w?.v,
      pressure: iaqi.p?.v,
      dominantPol: data.dominentpol,
      level: WAQI.aqiLevel(data.aqi),
    };
  },

  /** Get AQI level info from numeric AQI */
  aqiLevel(aqi) {
    if (aqi == null) return { label: 'Unknown', color: '#78909C', bg: 'rgba(120,144,156,0.15)', emoji: '❓' };
    if (aqi <= 50)  return { label: 'Good',           color: '#2E7D32', bg: 'rgba(46,125,50,0.12)',   emoji: '🌿', cls: 'aqi-good' };
    if (aqi <= 100) return { label: 'Moderate',       color: '#F9A825', bg: 'rgba(249,168,37,0.12)',  emoji: '😐', cls: 'aqi-moderate' };
    if (aqi <= 150) return { label: 'Unhealthy (SG)', color: '#EF6C00', bg: 'rgba(239,108,0,0.12)',   emoji: '😷', cls: 'aqi-unhealthy-sg' };
    if (aqi <= 200) return { label: 'Unhealthy',      color: '#C62828', bg: 'rgba(198,40,40,0.12)',   emoji: '😨', cls: 'aqi-unhealthy' };
    if (aqi <= 300) return { label: 'Very Unhealthy', color: '#6A1B9A', bg: 'rgba(106,27,154,0.12)',  emoji: '🚨', cls: 'aqi-very-unhealthy' };
    return         { label: 'Hazardous',              color: '#880E4F', bg: 'rgba(136,14,79,0.15)',   emoji: '☠️', cls: 'aqi-hazardous' };
  }
};

// =============================================================================
// WEATHER — Open-Meteo (Free, no API key required)
// =============================================================================
const Weather = {
  WMO_CODES: {
    0:'Clear Sky',1:'Mainly Clear',2:'Partly Cloudy',3:'Overcast',
    45:'Foggy',48:'Depositing Rime Fog',
    51:'Light Drizzle',53:'Moderate Drizzle',55:'Dense Drizzle',
    61:'Slight Rain',63:'Moderate Rain',65:'Heavy Rain',
    71:'Slight Snow',73:'Moderate Snow',75:'Heavy Snow',
    77:'Snow Grains',80:'Slight Rain Showers',81:'Moderate Rain Showers',82:'Violent Rain Showers',
    85:'Slight Snow Showers',86:'Heavy Snow Showers',
    95:'Thunderstorm',96:'Thunderstorm with Slight Hail',99:'Thunderstorm with Heavy Hail'
  },
  WMO_ICONS: {
    0:'☀️',1:'🌤️',2:'⛅',3:'☁️',45:'🌫️',48:'🌫️',
    51:'🌦️',53:'🌦️',55:'🌧️',61:'🌧️',63:'🌧️',65:'⛈️',
    71:'❄️',73:'❄️',75:'❄️',77:'🌨️',80:'🌦️',81:'🌧️',82:'⛈️',
    85:'🌨️',86:'🌨️',95:'⛈️',96:'⛈️',99:'⛈️'
  },

  /** Get full weather forecast for coordinates */
  async getForecast(lat, lng) {
    try {
      const url = `https://api.open-meteo.com/v1/forecast?latitude=${lat}&longitude=${lng}`
        + `&current=temperature_2m,relative_humidity_2m,apparent_temperature,precipitation,weather_code,wind_speed_10m,wind_direction_10m,surface_pressure,visibility`
        + `&hourly=temperature_2m,precipitation_probability,weather_code,wind_speed_10m`
        + `&daily=weather_code,temperature_2m_max,temperature_2m_min,precipitation_sum,wind_speed_10m_max,uv_index_max,sunrise,sunset`
        + `&timezone=auto&forecast_days=7`;
      const r = await fetch(url);
      return await r.json();
    } catch(e) { return null; }
  },

  /** Get air quality from Open-Meteo (PM2.5, PM10, NO2, O3, CO, European AQI) */
  async getAirQuality(lat, lng) {
    try {
      const url = `https://air-quality-api.open-meteo.com/v1/air-quality?latitude=${lat}&longitude=${lng}`
        + `&current=pm10,pm2_5,carbon_monoxide,nitrogen_dioxide,ozone,sulphur_dioxide,european_aqi,us_aqi`
        + `&hourly=pm10,pm2_5,european_aqi,us_aqi&timezone=auto`;
      const r = await fetch(url);
      return await r.json();
    } catch(e) { return null; }
  },

  wmoLabel(code) { return this.WMO_CODES[code] || 'Unknown'; },
  wmoIcon(code) { return this.WMO_ICONS[code] || '🌡️'; },

  windDirection(deg) {
    const dirs = ['N','NE','E','SE','S','SW','W','NW'];
    return dirs[Math.round(deg / 45) % 8];
  }
};

// =============================================================================
// Global City AQI Data — top cities worldwide
// =============================================================================
const GLOBAL_CITIES = [
  // Asia
  { city:'Beijing', country:'CN', lat:39.9042, lng:116.4074 },
  { city:'Shanghai', country:'CN', lat:31.2304, lng:121.4737 },
  { city:'Delhi', country:'IN', lat:28.6139, lng:77.2090 },
  { city:'Mumbai', country:'IN', lat:19.0760, lng:72.8777 },
  { city:'Kolkata', country:'IN', lat:22.5726, lng:88.3639 },
  { city:'Dhaka', country:'BD', lat:23.8103, lng:90.4125 },
  { city:'Lahore', country:'PK', lat:31.5204, lng:74.3587 },
  { city:'Karachi', country:'PK', lat:24.8607, lng:67.0011 },
  { city:'Bangkok', country:'TH', lat:13.7563, lng:100.5018 },
  { city:'Jakarta', country:'ID', lat:-6.2088, lng:106.8456 },
  { city:'Tokyo', country:'JP', lat:35.6762, lng:139.6503 },
  { city:'Seoul', country:'KR', lat:37.5665, lng:126.9780 },
  { city:'Kabul', country:'AF', lat:34.5553, lng:69.2075 },
  { city:'Kathmandu', country:'NP', lat:27.7172, lng:85.3240 },
  // Middle East
  { city:'Kuwait City', country:'KW', lat:29.3759, lng:47.9774 },
  { city:'Riyadh', country:'SA', lat:24.7136, lng:46.6753 },
  { city:'Dubai', country:'AE', lat:25.2048, lng:55.2708 },
  // Africa
  { city:'Cairo', country:'EG', lat:30.0444, lng:31.2357 },
  { city:'Lagos', country:'NG', lat:6.5244, lng:3.3792 },
  { city:'Johannesburg', country:'ZA', lat:-26.2041, lng:28.0473 },
  { city:'Nairobi', country:'KE', lat:-1.2921, lng:36.8219 },
  // Europe
  { city:'London', country:'GB', lat:51.5074, lng:-0.1278 },
  { city:'Paris', country:'FR', lat:48.8566, lng:2.3522 },
  { city:'Berlin', country:'DE', lat:52.5200, lng:13.4050 },
  { city:'Moscow', country:'RU', lat:55.7558, lng:37.6173 },
  { city:'Warsaw', country:'PL', lat:52.2297, lng:21.0122 },
  // Americas
  { city:'New York', country:'US', lat:40.7128, lng:-74.0060 },
  { city:'Los Angeles', country:'US', lat:34.0522, lng:-118.2437 },
  { city:'Mexico City', country:'MX', lat:19.4326, lng:-99.1332 },
  { city:'São Paulo', country:'BR', lat:-23.5505, lng:-46.6333 },
  { city:'Santiago', country:'CL', lat:-33.4489, lng:-70.6693 },
  // Australia
  { city:'Sydney', country:'AU', lat:-33.8688, lng:151.2093 },
  { city:'Melbourne', country:'AU', lat:-37.8136, lng:144.9631 },
];
