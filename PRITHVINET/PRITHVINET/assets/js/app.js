/**
 * PrithviNet – Global App JavaScript
 * Handles: Auth, Dark Mode, Sidebar, Navbar, Toast, Navigation, API helpers
 */

const API_BASE = '/PRITHVINET/api';

// ========== Auth ==========
const Auth = {
  getUser() { try { return JSON.parse(localStorage.getItem('pn_user')) || null; } catch { return null; } },
  getToken() { return localStorage.getItem('pn_token'); },
  isLoggedIn() { return !!this.getToken() && !!this.getUser(); },
  setSession(token, user) {
    localStorage.setItem('pn_token', token);
    localStorage.setItem('pn_user', JSON.stringify(user));
  },
  clearSession() {
    localStorage.removeItem('pn_token');
    localStorage.removeItem('pn_user');
  },
  requireAuth(redirectTo = '/PRITHVINET/login.html') {
    if (!this.isLoggedIn()) { window.location.href = redirectTo; return false; }
    return true;
  },
  requireGuest() {
    if (this.isLoggedIn()) { window.location.href = '/PRITHVINET/dashboard.html'; return false; }
    return true;
  },
  hasRole(roles) {
    const user = this.getUser();
    if (!user) return false;
    if (typeof roles === 'string') roles = [roles];
    return roles.includes(user.role);
  },
  logout() {
    this.clearSession();
    window.location.href = '/PRITHVINET/login.html';
  }
};

// ========== API Helper ==========
const API = {
  async request(endpoint, options = {}) {
    const token = Auth.getToken();
    const config = {
      headers: { 'Content-Type': 'application/json', ...(token ? { Authorization: `Bearer ${token}` } : {}) },
      ...options
    };
    if (config.body && typeof config.body === 'object') {
      config.body = JSON.stringify(config.body);
    }
    try {
      const res = await fetch(`${API_BASE}${endpoint}`, config);
      const data = await res.json();
      if (res.status === 401) { Auth.clearSession(); window.location.href = '/PRITHVINET/login.html'; }
      return { ok: res.ok, status: res.status, data };
    } catch (err) {
      return { ok: false, status: 0, data: { error: 'Network error. Please try again.' } };
    }
  },
  get(endpoint, params = {}) {
    const q = new URLSearchParams(params).toString();
    return this.request(`${endpoint}${q ? '?' + q : ''}`, { method: 'GET' });
  },
  post(endpoint, body) { return this.request(endpoint, { method: 'POST', body }); },
  put(endpoint, body) { return this.request(endpoint, { method: 'PUT', body }); },
  delete(endpoint) { return this.request(endpoint, { method: 'DELETE' }); }
};

// ========== Toast ==========
const Toast = {
  container: null,
  init() {
    if (!document.getElementById('toast-container')) {
      const el = document.createElement('div');
      el.id = 'toast-container';
      document.body.appendChild(el);
    }
    this.container = document.getElementById('toast-container');
  },
  show(message, type = 'info', duration = 3500) {
    if (!this.container) this.init();
    const icons = { success: '✅', error: '❌', warning: '⚠️', info: 'ℹ️' };
    const toast = document.createElement('div');
    toast.className = `toast ${type}`;
    toast.innerHTML = `<span>${icons[type] || icons.info}</span><span>${message}</span>`;
    this.container.appendChild(toast);
    setTimeout(() => {
      toast.style.animation = 'toast-out 0.4s ease forwards';
      setTimeout(() => toast.remove(), 400);
    }, duration);
  },
  success(msg) { this.show(msg, 'success'); },
  error(msg) { this.show(msg, 'error'); },
  warning(msg) { this.show(msg, 'warning'); },
  info(msg) { this.show(msg, 'info'); }
};

// ========== Theme / Dark Mode ==========
const Theme = {
  init() {
    const saved = localStorage.getItem('pn_theme') || 'light';
    this.apply(saved);
  },
  apply(theme) {
    document.documentElement.setAttribute('data-theme', theme);
    localStorage.setItem('pn_theme', theme);
    const toggle = document.getElementById('theme-toggle');
    if (toggle) toggle.classList.toggle('dark', theme === 'dark');
  },
  toggle() {
    const current = localStorage.getItem('pn_theme') || 'light';
    this.apply(current === 'dark' ? 'light' : 'dark');
  }
};

// ========== Sidebar ==========
const Sidebar = {
  isCollapsed: false,
  isMobileOpen: false,
  init() {
    this.isCollapsed = localStorage.getItem('pn_sidebar') === 'collapsed';
    this.apply();
    // Mark active nav item
    const current = window.location.pathname.split('/').pop().replace('.html', '');
    document.querySelectorAll('.nav-item').forEach(item => {
      const href = item.getAttribute('href') || '';
      if (href.includes(current)) item.classList.add('active');
    });
  },
  apply() {
    const sidebar = document.getElementById('sidebar');
    const main = document.getElementById('main-content');
    const navbar = document.getElementById('main-navbar');
    if (!sidebar) return;
    sidebar.classList.toggle('collapsed', this.isCollapsed);
    main?.classList.toggle('sidebar-collapsed', this.isCollapsed);
    navbar?.classList.toggle('sidebar-collapsed', this.isCollapsed);
    localStorage.setItem('pn_sidebar', this.isCollapsed ? 'collapsed' : 'expanded');
  },
  toggle() {
    if (window.innerWidth <= 768) {
      this.isMobileOpen = !this.isMobileOpen;
      document.getElementById('sidebar')?.classList.toggle('mobile-open', this.isMobileOpen);
      document.getElementById('sidebar-overlay')?.classList.toggle('active', this.isMobileOpen);
    } else {
      this.isCollapsed = !this.isCollapsed;
      this.apply();
    }
  },
  closeMobile() {
    this.isMobileOpen = false;
    document.getElementById('sidebar')?.classList.remove('mobile-open');
    document.getElementById('sidebar-overlay')?.classList.remove('active');
  }
};

// ========== Navbar Builder ==========
function buildNavbar(title = 'Dashboard') {
  const user = Auth.getUser();
  const initials = user ? user.name.split(' ').map(n => n[0]).join('').substring(0, 2).toUpperCase() : '?';
  return `
    <nav class="navbar" id="main-navbar">
      <div class="navbar-left">
        <button class="hamburger-btn" onclick="Sidebar.toggle()" aria-label="Toggle sidebar">
          <span></span><span></span><span></span>
        </button>
        <span class="nav-title">${title}</span>
      </div>
      <div class="navbar-right">
        <button class="theme-toggle" id="theme-toggle" onclick="Theme.toggle()" aria-label="Toggle dark mode"></button>
        <button class="notif-btn" onclick="window.location.href='/PRITHVINET/alerts.html'" aria-label="Alerts">
          🔔<span class="badge-dot" id="alert-dot" style="display:none"></span>
        </button>
        <div class="user-avatar" style="cursor:pointer" onclick="window.location.href='/PRITHVINET/dashboard.html'" title="${user?.name || 'User'}">
          ${initials}
        </div>
        <button class="btn btn-sm btn-secondary" onclick="Auth.logout()">↩ Logout</button>
      </div>
    </nav>`;
}

// ========== Sidebar Builder ==========
function buildSidebar() {
  const user = Auth.getUser();
  const role = user?.role || 'citizen';
  const pages = window.location.pathname.split('/').pop();
  
  const allItems = [
    { href: 'dashboard.html', icon: '📊', label: 'Dashboard', roles: ['super_admin','regional_officer','monitoring_team','industry_user'] },
    { href: 'monitoring.html', icon: '🌡️', label: 'Monitoring', roles: ['super_admin','regional_officer','monitoring_team'] },
    { href: 'compliance.html', icon: '🏭', label: 'Compliance', roles: ['super_admin','regional_officer','industry_user'] },
    { href: 'map.html', icon: '🗺️', label: 'Geo Map', roles: ['super_admin','regional_officer','monitoring_team','industry_user','citizen'] },
    { href: 'alerts.html', icon: '🔔', label: 'Alerts', roles: ['super_admin','regional_officer','monitoring_team'], badge: true },
    { href: 'analytics.html', icon: '📈', label: 'Analytics', roles: ['super_admin','regional_officer'] },
    { href: 'forecasting.html', icon: '🔮', label: 'Forecasting', roles: ['super_admin','regional_officer','monitoring_team'] },
    { href: 'assistant.html', icon: '🤖', label: 'AI Assistant', roles: ['super_admin','regional_officer','monitoring_team','industry_user'] },
    { href: 'citizen.html', icon: '🌱', label: 'Citizen Portal', roles: ['super_admin','citizen'] },
  ];

  const items = allItems.filter(i => i.roles.includes(role) || role === 'super_admin');
  const initials = user ? user.name.split(' ').map(n => n[0]).join('').substring(0, 2).toUpperCase() : '?';
  const roleLabel = (role || '').replace('_', ' ').replace(/\b\w/g, l => l.toUpperCase());

  return `
    <div class="sidebar-overlay" id="sidebar-overlay" onclick="Sidebar.closeMobile()"></div>
    <aside class="sidebar" id="sidebar">
      <a href="/PRITHVINET/index.html" class="sidebar-logo" title="Go to Home" style="text-decoration:none;cursor:pointer">
        <div class="logo-icon">🌿</div>
        <div class="logo-text"><h2>PrithviNet</h2><span>Env. Monitoring</span></div>
      </a>
      <nav class="sidebar-nav">
        <div class="nav-section-title">Main Menu</div>
        ${items.map(item => `
          <a href="/PRITHVINET/${item.href}" class="nav-item ${pages === item.href ? 'active' : ''}">
            <span class="nav-icon">${item.icon}</span>
            <span class="nav-label">${item.label}</span>
            ${item.badge ? '<span class="nav-badge" id="alert-count-badge" style="display:none">0</span>' : ''}
          </a>
        `).join('')}
      </nav>
      <div class="sidebar-footer">
        <div class="user-card">
          <div class="user-avatar">${initials}</div>
          <div class="user-info">
            <div class="user-name">${user?.name || 'Guest'}</div>
            <div class="user-role">${roleLabel}</div>
          </div>
        </div>
      </div>
    </aside>`;
}

// ========== App Initializer ==========
function initApp(pageTitle = 'Dashboard', requireAuth = true) {
  Theme.init();
  Toast.init();
  if (requireAuth && !Auth.requireAuth()) return;
  
  document.body.insertAdjacentHTML('afterbegin', buildSidebar());
  const mainContent = document.getElementById('app-root');
  if (mainContent) {
    mainContent.insertAdjacentHTML('afterbegin', buildNavbar(pageTitle));
  }
  
  Sidebar.init();
  loadAlertCount();
}

function initPublicApp() {
  Theme.init();
  Toast.init();
}

// ========== Load Alert Count ==========
async function loadAlertCount() {
  try {
    const res = await API.get('/alerts/alerts.php', { is_read: 0, limit: 1 });
    if (res.ok) {
      const unread = res.data.counts?.unread || 0;
      const dot = document.getElementById('alert-dot');
      const badge = document.getElementById('alert-count-badge');
      if (dot) dot.style.display = unread > 0 ? 'block' : 'none';
      if (badge) { badge.textContent = unread > 99 ? '99+' : unread; badge.style.display = unread > 0 ? 'inline-flex' : 'none'; }
    }
  } catch {}
}

// ========== Tabs ==========
function initTabs(containerSelector = '.tabs') {
  document.querySelectorAll(containerSelector + ' .tab-btn').forEach(btn => {
    btn.addEventListener('click', () => {
      const target = btn.dataset.tab;
      const parent = btn.closest('.tab-wrapper') || document;
      parent.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
      parent.querySelectorAll('.tab-content').forEach(c => c.classList.remove('active'));
      btn.classList.add('active');
      parent.querySelector(`#tab-${target}`)?.classList.add('active');
    });
  });
}

// ========== Modal ==========
const Modal = {
  open(id) { document.getElementById(id)?.classList.add('active'); },
  close(id) { document.getElementById(id)?.classList.remove('active'); },
  closeAll() { document.querySelectorAll('.modal-overlay.active').forEach(m => m.classList.remove('active')); }
};
document.addEventListener('keydown', e => { if (e.key === 'Escape') Modal.closeAll(); });
document.addEventListener('click', e => { if (e.target.classList.contains('modal-overlay')) Modal.closeAll(); });

// ========== Formatting Helpers ==========
const Format = {
  date(d) { return d ? new Date(d).toLocaleDateString('en-IN', { day: '2-digit', month: 'short', year: 'numeric' }) : 'N/A'; },
  datetime(d) { return d ? new Date(d).toLocaleString('en-IN', { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' }) : 'N/A'; },
  number(n, dec = 1) { return Number(n).toFixed(dec); },
  aqiLabel(aqi) {
    if (aqi <= 50) return {label:'Good',cls:'aqi-good'};
    if (aqi <= 100) return {label:'Moderate',cls:'aqi-moderate'};
    if (aqi <= 150) return {label:'Unhealthy (SG)',cls:'aqi-unhealthy-s'};
    if (aqi <= 200) return {label:'Unhealthy',cls:'aqi-unhealthy'};
    if (aqi <= 300) return {label:'Very Unhealthy',cls:'aqi-very-unhealthy'};
    return {label:'Hazardous',cls:'aqi-hazardous'};
  },
  badge(status) { return `<span class="badge badge-${status}">${status?.replace(/-/g,' ')}</span>`; },
  severityBadge(sev) { return `<span class="badge badge severity-${sev}">${sev}</span>`; }
};

// ========== Counter Animation ==========
function animateCounter(el, target, duration = 1500, prefix = '', suffix = '') {
  let start = 0;
  const step = target / (duration / 16);
  const timer = setInterval(() => {
    start += step;
    if (start >= target) { start = target; clearInterval(timer); }
    el.textContent = prefix + Math.round(start).toLocaleString() + suffix;
  }, 16);
}

// ========== CSV Export ==========
function exportCSV(rows, headers, filename = 'export.csv') {
  const lines = [headers.join(','), ...rows.map(r => headers.map(h => `"${(r[h] || '')}"`).join(','))];
  const blob = new Blob([lines.join('\n')], { type: 'text/csv' });
  const url = URL.createObjectURL(blob);
  const a = document.createElement('a');
  a.href = url; a.download = filename; a.click();
  URL.revokeObjectURL(url);
}

// ========== PDF Export ==========
async function exportPDF(elementId, filename = 'report.pdf') {
  if (typeof window.jspdf === 'undefined') {
    Toast.error('PDF library not loaded');
    return;
  }
  const { jsPDF } = window.jspdf;
  const doc = new jsPDF();
  const el = document.getElementById(elementId);
  if (!el) return;
  doc.html(el, {
    callback: (d) => d.save(filename),
    x: 10, y: 10, width: 190
  });
}

// ========== Chart Defaults ==========
function getChartColors(count = 6) {
  const colors = ['#00897B','#1565C0','#FF8F00','#D32F2F','#6A1B9A','#2E7D32','#0277BD','#E64A19'];
  return colors.slice(0, count);
}

function defaultChartOptions(title = '') {
  const isDark = localStorage.getItem('pn_theme') === 'dark';
  const textColor = isDark ? '#9CB4CC' : '#546E7A';
  const gridColor = isDark ? 'rgba(255,255,255,0.06)' : 'rgba(0,0,0,0.06)';
  return {
    responsive: true,
    maintainAspectRatio: false,
    plugins: {
      legend: { labels: { color: textColor, usePointStyle: true, padding: 16, font: { family: 'Inter', size: 12 } } },
      title: title ? { display: true, text: title, color: textColor, font: { family: 'Poppins', size: 14, weight: '700' } } : { display: false },
      tooltip: { 
        backgroundColor: isDark ? '#132236' : '#fff',
        titleColor: isDark ? '#E8F0FE' : '#1A2332',
        bodyColor: textColor,
        borderColor: isDark ? 'rgba(255,255,255,0.08)' : 'rgba(0,0,0,0.08)',
        borderWidth: 1,
        cornerRadius: 10,
        padding: 12,
        boxPadding: 4
      }
    },
    scales: {
      x: { ticks: { color: textColor, font: { family: 'Inter', size: 11 } }, grid: { color: gridColor } },
      y: { ticks: { color: textColor, font: { family: 'Inter', size: 11 } }, grid: { color: gridColor } }
    }
  };
}

// ========== Demo Data Generator ==========
function generateDemoData(days = 7, base = 80, variance = 30) {
  return Array.from({ length: days }, (_, i) => ({
    day: i,
    value: Math.max(0, base + (Math.random() - 0.5) * variance * 2)
  }));
}

function getLast7Days() {
  return Array.from({ length: 7 }, (_, i) => {
    const d = new Date();
    d.setDate(d.getDate() - (6 - i));
    return d.toLocaleDateString('en-IN', { day: 'numeric', month: 'short' });
  });
}
