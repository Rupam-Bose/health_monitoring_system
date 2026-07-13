/**
 * IoT Health Monitor — Dashboard JavaScript
 * Real-time data polling, Chart.js visualizations, live card updates
 */

const POLL_INTERVAL = 5000; // ms

// ============================================================
//  Chart Configuration
// ============================================================
const chartDefaults = {
    responsive: true,
    maintainAspectRatio: true,
    interaction: { intersect: false, mode: 'index' },
    plugins: {
        legend: {
            labels: {
                color: '#94a3b8',
                font: { family: 'Inter', size: 11 },
                boxWidth: 12,
            }
        },
        tooltip: {
            backgroundColor: '#1a2235',
            borderColor: 'rgba(255,255,255,0.1)',
            borderWidth: 1,
            titleColor: '#f1f5f9',
            bodyColor: '#94a3b8',
        }
    },
    scales: {
        x: {
            ticks: { color: '#64748b', font: { size: 10 }, maxTicksLimit: 8 },
            grid: { color: 'rgba(255,255,255,0.04)' },
        },
        y: {
            ticks: { color: '#64748b', font: { size: 10 } },
            grid: { color: 'rgba(255,255,255,0.04)' },
        }
    }
};

// Mini sparkline config
const sparkConfig = (color) => ({
    responsive: true,
    maintainAspectRatio: false,
    plugins: { legend: { display: false }, tooltip: { enabled: false } },
    scales: { x: { display: false }, y: { display: false } },
    elements: {
        point: { radius: 0 },
        line: { borderWidth: 2, tension: 0.4 },
    },
    datasets: { line: { fill: true } },
});

// ============================================================
//  Initialize Charts
// ============================================================
let vitalsChart, envChart;
let miniCharts = {};

function initCharts(readings) {
    const labels = readings.map(r => formatTime(r.created_at));
    const hrs = readings.map(r => r.heart_rate || null);
    const spo2s = readings.map(r => r.spo2 || null);
    const bodyTs = readings.map(r => r.body_temp);
    const roomTs = readings.map(r => r.room_temp);
    const hums = readings.map(r => r.humidity);

    // -- Vitals Chart --
    const vitalsCtx = document.getElementById('chart-vitals')?.getContext('2d');
    if (vitalsCtx) {
        vitalsChart = new Chart(vitalsCtx, {
            type: 'line',
            data: {
                labels,
                datasets: [
                    {
                        label: 'Heart Rate (bpm)',
                        data: hrs,
                        borderColor: '#ef4444',
                        backgroundColor: 'rgba(239,68,68,0.1)',
                        fill: true, tension: 0.4,
                        pointRadius: 2,
                    },
                    {
                        label: 'SpO₂ (%)',
                        data: spo2s,
                        borderColor: '#3b82f6',
                        backgroundColor: 'rgba(59,130,246,0.1)',
                        fill: true, tension: 0.4,
                        pointRadius: 2,
                        yAxisID: 'y2',
                    }
                ]
            },
            options: {
                ...chartDefaults,
                scales: {
                    ...chartDefaults.scales,
                    y: { ...chartDefaults.scales.y, position: 'left', title: { display: true, text: 'BPM', color: '#64748b' } },
                    y2: { ...chartDefaults.scales.y, position: 'right', title: { display: true, text: 'SpO₂ %', color: '#64748b' }, grid: { drawOnChartArea: false } },
                }
            }
        });
    }

    // -- Environment Chart --
    const envCtx = document.getElementById('chart-env')?.getContext('2d');
    if (envCtx) {
        envChart = new Chart(envCtx, {
            type: 'line',
            data: {
                labels,
                datasets: [
                    {
                        label: 'Body Temp (°C)',
                        data: bodyTs,
                        borderColor: '#f97316',
                        backgroundColor: 'rgba(249,115,22,0.1)',
                        fill: true, tension: 0.4, pointRadius: 2,
                    },
                    {
                        label: 'Room Temp (°C)',
                        data: roomTs,
                        borderColor: '#14b8a6',
                        backgroundColor: 'rgba(20,184,166,0.1)',
                        fill: true, tension: 0.4, pointRadius: 2,
                    },
                    {
                        label: 'Humidity (%)',
                        data: hums,
                        borderColor: '#6366f1',
                        backgroundColor: 'rgba(99,102,241,0.1)',
                        fill: true, tension: 0.4, pointRadius: 2,
                        yAxisID: 'y2',
                    }
                ]
            },
            options: {
                ...chartDefaults,
                scales: {
                    ...chartDefaults.scales,
                    y: { ...chartDefaults.scales.y, position: 'left', title: { display: true, text: '°C', color: '#64748b' } },
                    y2: { ...chartDefaults.scales.y, position: 'right', title: { display: true, text: 'Humidity %', color: '#64748b' }, grid: { drawOnChartArea: false } },
                }
            }
        });
    }

    // -- Mini sparklines --
    const sparklineMap = {
        'mini-hr': { data: hrs, color: '#ef4444' },
        'mini-spo2': { data: spo2s, color: '#3b82f6' },
        'mini-bodytemp': { data: bodyTs, color: '#f97316' },
        'mini-roomtemp': { data: roomTs, color: '#14b8a6' },
        'mini-humidity': { data: hums, color: '#6366f1' },
        'mini-gas': { data: readings.map(r => r.gas_level), color: '#a855f7' },
    };

    for (const [id, cfg] of Object.entries(sparklineMap)) {
        const el = document.getElementById(id);
        if (!el) continue;
        miniCharts[id] = new Chart(el.getContext('2d'), {
            type: 'line',
            data: {
                labels: labels,
                datasets: [{
                    data: cfg.data,
                    borderColor: cfg.color,
                    backgroundColor: cfg.color + '22',
                    fill: true,
                }]
            },
            options: sparkConfig(cfg.color),
        });
    }
}

// ============================================================
//  Update Charts with new data
// ============================================================
function updateCharts(readings) {
    const labels = readings.map(r => formatTime(r.created_at));
    const hrs = readings.map(r => r.heart_rate || null);
    const spo2s = readings.map(r => r.spo2 || null);
    const bodyTs = readings.map(r => r.body_temp);
    const roomTs = readings.map(r => r.room_temp);
    const hums = readings.map(r => r.humidity);
    const gases = readings.map(r => r.gas_level);

    if (vitalsChart) {
        vitalsChart.data.labels = labels;
        vitalsChart.data.datasets[0].data = hrs;
        vitalsChart.data.datasets[1].data = spo2s;
        vitalsChart.update('none');
    }
    if (envChart) {
        envChart.data.labels = labels;
        envChart.data.datasets[0].data = bodyTs;
        envChart.data.datasets[1].data = roomTs;
        envChart.data.datasets[2].data = hums;
        envChart.update('none');
    }

    const sparkData = {
        'mini-hr': hrs, 'mini-spo2': spo2s, 'mini-bodytemp': bodyTs,
        'mini-roomtemp': roomTs, 'mini-humidity': hums, 'mini-gas': gases
    };
    for (const [id, data] of Object.entries(sparkData)) {
        if (miniCharts[id]) {
            miniCharts[id].data.labels = labels;
            miniCharts[id].data.datasets[0].data = data;
            miniCharts[id].update('none');
        }
    }
}

// ============================================================
//  Update Cards with latest reading
// ============================================================
function updateCards(r) {
    setText('val-hr', r.heart_rate || '—');
    setText('val-spo2', r.spo2 || '—');
    setText('val-bodytemp', r.body_temp ? r.body_temp.toFixed(1) : '—');
    setText('val-roomtemp', r.room_temp ? r.room_temp.toFixed(1) : '—');
    setText('val-humidity', r.humidity ? r.humidity.toFixed(1) : '—');
    setText('val-gas', r.gas_level ?? '—');
    setText('fan-status', r.fan_active ? 'ON 🌀' : 'OFF');
    setText('window-status', r.window_open ? 'OPEN 🪟' : 'Closed');

    // Badges
    setBadge('badge-fan', r.fan_active, 'ON', 'OFF');
    setBadge('badge-window', r.window_open, 'OPEN', 'CLOSED');
    setAlertBadge('badge-gas', r.gas_alert, 'ACTIVE', 'Clear');
    setAlertBadge('badge-fall', r.fall_detected, '⚠️ FALL!', 'Normal');

    // Card danger state
    const gasCard = document.getElementById('card-gas');
    if (gasCard) gasCard.classList.toggle('card-danger', r.gas_alert);

    // HR status
    updateHRStatus(r.heart_rate);
    updateSpO2Status(r.spo2);
    updateBodyTempStatus(r.body_temp);

    // Last update time
    setText('last-update-time', formatTime(r.created_at));

    // Alert banners
    updateAlertBanners(r);
}

function updateHRStatus(hr) {
    const el = document.getElementById('status-hr');
    if (!el) return;
    if (!hr || hr === 0) { el.textContent = 'No reading'; el.className = 'card-status'; }
    else if (hr < 60) { el.textContent = 'Low (Bradycardia)'; el.className = 'card-status status-warn'; }
    else if (hr <= 100) { el.textContent = 'Normal'; el.className = 'card-status status-normal'; }
    else if (hr <= 120) { el.textContent = 'Elevated'; el.className = 'card-status status-warn'; }
    else { el.textContent = 'High (Tachycardia)'; el.className = 'card-status status-crit'; }
}

function updateSpO2Status(spo2) {
    const el = document.getElementById('status-spo2');
    if (!el) return;
    if (!spo2 || spo2 === 0) { el.textContent = 'No reading'; el.className = 'card-status'; }
    else if (spo2 >= 95) { el.textContent = 'Normal'; el.className = 'card-status status-normal'; }
    else if (spo2 >= 90) { el.textContent = 'Low — monitor closely'; el.className = 'card-status status-warn'; }
    else { el.textContent = 'Critical!'; el.className = 'card-status status-crit'; }
}

function updateBodyTempStatus(temp) {
    const el = document.getElementById('status-bodytemp');
    if (!el) return;
    if (!temp || temp === 0) { el.textContent = 'No reading'; el.className = 'card-status'; }
    else if (temp < 35) { el.textContent = 'Hypothermia'; el.className = 'card-status status-crit'; }
    else if (temp <= 37.5) { el.textContent = 'Normal'; el.className = 'card-status status-normal'; }
    else if (temp <= 38.5) { el.textContent = 'Fever'; el.className = 'card-status status-warn'; }
    else { el.textContent = 'High Fever!'; el.className = 'card-status status-crit'; }
}

function updateAlertBanners(r) {
    const container = document.getElementById('alert-container');
    if (!container) return;
    container.innerHTML = '';

    if (r.gas_alert) {
        container.innerHTML += `
      <div class="alert alert-danger pulse-alert">
        <i data-lucide="wind"></i>
        <strong>⚠️ TOXIC GAS DETECTED!</strong> Window opened automatically. Fan is ON.
      </div>`;
    }
    if (r.fall_detected) {
        container.innerHTML += `
      <div class="alert alert-danger pulse-alert">
        <i data-lucide="alert-triangle"></i>
        <strong>🚨 FALL DETECTED!</strong> Patient may need immediate assistance.
      </div>`;
    }

    lucide.createIcons();
}

// ============================================================
//  Polling Loop
// ============================================================
let allReadings = [];

async function fetchLatest() {
    try {
        const [latestRes, historyRes] = await Promise.all([
            fetch('/api/sensor-data/latest', { headers: { 'Accept': 'application/json' } }),
            fetch('/api/sensor-data?limit=50', { headers: { 'Accept': 'application/json' } }),
        ]);

        if (latestRes.ok) {
            const latest = await latestRes.json();
            updateCards(latest);
            setConnectionStatus(true);
        }

        if (historyRes.ok) {
            allReadings = await historyRes.json();
            updateCharts(allReadings);
        }
    } catch (e) {
        setConnectionStatus(false);
        console.warn('Poll error:', e);
    }
}

function setConnectionStatus(connected) {
    const dot = document.getElementById('connection-status');
    const text = document.getElementById('status-text');
    if (dot) { dot.className = 'status-dot ' + (connected ? 'connected' : 'error'); }
    if (text) { text.textContent = connected ? 'Live' : 'Disconnected'; }
}

// ============================================================
//  Helpers
// ============================================================
function setText(id, val) {
    const el = document.getElementById(id);
    if (el) el.textContent = val;
}

function setBadge(id, condition, trueText, falseText) {
    const el = document.getElementById(id);
    if (!el) return;
    el.textContent = condition ? trueText : falseText;
    el.className = 'badge';
}

function setAlertBadge(id, condition, trueText, falseText) {
    const el = document.getElementById(id);
    if (!el) return;
    el.textContent = condition ? trueText : falseText;
    el.className = 'badge ' + (condition ? 'badge-danger' : 'badge-ok');
}

function formatTime(dateStr) {
    if (!dateStr) return '—';
    try {
        return new Date(dateStr).toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit', second: '2-digit' });
    } catch { return dateStr; }
}

// ============================================================
//  Boot
// ============================================================
document.addEventListener('DOMContentLoaded', () => {
    // Init charts with server-rendered data if available
    const initialData = window.INITIAL_DATA?.readings || [];
    if (initialData.length > 0) {
        initCharts(initialData);
        if (initialData.length > 0) {
            updateCards(initialData[initialData.length - 1]);
        }
    } else {
        // Init empty charts
        initCharts([]);
    }

    // Start polling
    fetchLatest();
    setInterval(fetchLatest, POLL_INTERVAL);
});
