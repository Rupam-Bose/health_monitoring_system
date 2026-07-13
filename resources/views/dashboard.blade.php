@extends('layouts.app')

@section('title', 'Dashboard')
@section('page-title', 'Live Dashboard')
@section('page-subtitle', 'Real-time patient health monitoring')

@section('content')

    {{-- ===== ALERT BANNERS ===== --}}
    <div id="alert-container">
        @if($latest && $latest->gas_alert)
            <div class="alert alert-danger pulse-alert">
                <i data-lucide="wind"></i>
                <strong>⚠️ TOXIC GAS DETECTED!</strong> Window opened automatically. Fan is ON.
            </div>
        @endif

        @if($latest && $latest->fall_detected)
            <div class="alert alert-danger pulse-alert">
                <i data-lucide="alert-triangle"></i>
                <strong>🚨 FALL DETECTED!</strong> Patient may need immediate assistance.
            </div>
        @endif
    </div>

    {{-- ===== VITALS CARDS ROW ===== --}}
    <section class="section-title">Vital Signs</section>
    <div class="cards-grid">

        {{-- Heart Rate --}}
        <div class="metric-card" id="card-hr">
            <div class="card-header">
                <div class="card-icon icon-red">
                    <i data-lucide="heart-pulse"></i>
                </div>
                <span class="card-label">Heart Rate</span>
            </div>
            <div class="card-value">
                <span id="val-hr">{{ $latest ? $latest->heart_rate : '—' }}</span>
                <span class="card-unit">bpm</span>
            </div>
            <div class="card-status status-normal" id="status-hr">
                {{ $latest ? $latest->heart_rate_status : 'No reading' }}
            </div>
            <canvas class="mini-chart" id="mini-hr"></canvas>
        </div>

        {{-- SpO2 --}}
        <div class="metric-card" id="card-spo2">
            <div class="card-header">
                <div class="card-icon icon-blue">
                    <i data-lucide="droplets"></i>
                </div>
                <span class="card-label">Blood Oxygen (SpO₂)</span>
            </div>
            <div class="card-value">
                <span id="val-spo2">{{ $latest ? $latest->spo2 : '—' }}</span>
                <span class="card-unit">%</span>
            </div>
            <div class="card-status status-normal" id="status-spo2">
                {{ $latest ? $latest->spo2_status : 'No reading' }}
            </div>
            <canvas class="mini-chart" id="mini-spo2"></canvas>
        </div>

        {{-- Body Temperature --}}
        <div class="metric-card" id="card-bodytemp">
            <div class="card-header">
                <div class="card-icon icon-orange">
                    <i data-lucide="thermometer"></i>
                </div>
                <span class="card-label">Body Temperature</span>
            </div>
            <div class="card-value">
                <span id="val-bodytemp">{{ $latest ? number_format($latest->body_temp, 1) : '—' }}</span>
                <span class="card-unit">°C</span>
            </div>
            <div class="card-status status-normal" id="status-bodytemp">
                {{ $latest ? $latest->body_temp_status : 'No reading' }}
            </div>
            <canvas class="mini-chart" id="mini-bodytemp"></canvas>
        </div>

        {{-- Room Temperature --}}
        <div class="metric-card" id="card-roomtemp">
            <div class="card-header">
                <div class="card-icon icon-teal">
                    <i data-lucide="home"></i>
                </div>
                <span class="card-label">Room Temperature</span>
            </div>
            <div class="card-value">
                <span id="val-roomtemp">{{ $latest ? number_format($latest->room_temp, 1) : '—' }}</span>
                <span class="card-unit">°C</span>
            </div>
            <div class="card-status" id="status-roomtemp">
                Fan: <span id="fan-status">{{ $latest && $latest->fan_active ? 'ON 🌀' : 'OFF' }}</span>
            </div>
            <canvas class="mini-chart" id="mini-roomtemp"></canvas>
        </div>

        {{-- Humidity --}}
        <div class="metric-card" id="card-humidity">
            <div class="card-header">
                <div class="card-icon icon-indigo">
                    <i data-lucide="cloud-rain"></i>
                </div>
                <span class="card-label">Humidity</span>
            </div>
            <div class="card-value">
                <span id="val-humidity">{{ $latest ? number_format($latest->humidity, 1) : '—' }}</span>
                <span class="card-unit">%</span>
            </div>
            <div class="card-status" id="status-humidity">Room humidity level</div>
            <canvas class="mini-chart" id="mini-humidity"></canvas>
        </div>

        {{-- Gas Level --}}
        <div class="metric-card {{ ($latest && $latest->gas_alert) ? 'card-danger' : '' }}" id="card-gas">
            <div class="card-header">
                <div class="card-icon icon-purple">
                    <i data-lucide="wind"></i>
                </div>
                <span class="card-label">Air Quality (Gas)</span>
            </div>
            <div class="card-value">
                <span id="val-gas">{{ $latest ? $latest->gas_level : '—' }}</span>
                <span class="card-unit">ADC</span>
            </div>
            <div class="card-status" id="status-gas">
                Window: <span id="window-status">{{ $latest && $latest->window_open ? 'OPEN 🪟' : 'Closed' }}</span>
            </div>
            <canvas class="mini-chart" id="mini-gas"></canvas>
        </div>

    </div>

    {{-- ===== CHARTS ROW ===== --}}
    <section class="section-title" style="margin-top:2rem">History Charts</section>
    <div class="charts-grid">
        <div class="chart-card">
            <h3>Heart Rate & SpO₂ (last 50 readings)</h3>
            <canvas id="chart-vitals"></canvas>
        </div>
        <div class="chart-card">
            <h3>Temperature & Humidity (last 50 readings)</h3>
            <canvas id="chart-env"></canvas>
        </div>
    </div>

    {{-- ===== BOTTOM ROW: Status + Medicine ===== --}}
    <div class="bottom-grid">

        {{-- System Status --}}
        <div class="status-card">
            <h3><i data-lucide="activity"></i> System Status</h3>
            <div class="status-list">
                <div class="status-item">
                    <span>Fan</span>
                    <span class="badge" id="badge-fan">{{ $latest && $latest->fan_active ? 'ON' : 'OFF' }}</span>
                </div>
                <div class="status-item">
                    <span>Window</span>
                    <span class="badge" id="badge-window">{{ $latest && $latest->window_open ? 'OPEN' : 'CLOSED' }}</span>
                </div>
                <div class="status-item">
                    <span>Gas Alert</span>
                    <span class="badge badge-{{ ($latest && $latest->gas_alert) ? 'danger' : 'ok' }}" id="badge-gas">
                        {{ ($latest && $latest->gas_alert) ? 'ACTIVE' : 'Clear' }}
                    </span>
                </div>
                <div class="status-item">
                    <span>Fall Detection</span>
                    <span class="badge badge-{{ ($latest && $latest->fall_detected) ? 'danger' : 'ok' }}" id="badge-fall">
                        {{ ($latest && $latest->fall_detected) ? '⚠️ FALL!' : 'Normal' }}
                    </span>
                </div>
            </div>
            <div class="alert-counts">
                <div class="alert-count-item">
                    <span class="count-number text-danger">{{ $alertCounts['gas_alerts'] }}</span>
                    <span class="count-label">Gas Alerts (24h)</span>
                </div>
                <div class="alert-count-item">
                    <span class="count-number text-warning">{{ $alertCounts['falls'] }}</span>
                    <span class="count-label">Falls (24h)</span>
                </div>
            </div>
        </div>

        {{-- Medicine Reminders Today --}}
        <div class="status-card medicine-card">
            <h3><i data-lucide="pill"></i> Medicine Reminders</h3>
            @if($medicines->isEmpty())
                <p class="empty-state">No medicines configured. <a href="{{ route('medicines') }}">Add one →</a></p>
            @else
                <div class="medicine-list">
                    @foreach($medicines->where('is_active', true) as $med)
                        <div class="medicine-item">
                            <div class="med-time">{{ $med->formatted_time }}</div>
                            <div class="med-info">
                                <span class="med-name">{{ $med->name }}</span>
                                @if($med->dosage)
                                    <span class="med-dosage">{{ $med->dosage }}</span>
                                @endif
                            </div>
                            <div class="med-track">🔊 Track {{ $med->audio_track }}</div>
                        </div>
                    @endforeach
                </div>
                <a href="{{ route('medicines') }}" class="btn-link">Manage all →</a>
            @endif

            @if($recentLogs->isNotEmpty())
                <h4 style="margin-top:1rem">Recent Announcements</h4>
                <div class="log-list">
                    @foreach($recentLogs as $log)
                        <div class="log-item">
                            <span class="log-name">{{ $log->medicine->name ?? 'N/A' }}</span>
                            <span class="log-time">{{ $log->announced_at->diffForHumans() }}</span>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

    </div>

@endsection

@section('scripts')
    <script>
    // Pass initial data to JS
    window.INITIAL_DATA = {
        readings: @json(\App\Models\SensorReading::latest()->limit(50)->get()->reverse()->values())
    };
    </script>
@endsection
