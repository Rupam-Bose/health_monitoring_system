@extends('layouts.app')

@section('title', 'Medicine Reminders')
@section('page-title', 'Medicine Reminders')
@section('page-subtitle', 'Manage medicine schedule and audio track assignments')

@section('content')

    <div class="medicines-layout">

        {{-- ===== ADD MEDICINE FORM ===== --}}
        <div class="form-card">
            <h3><i data-lucide="plus-circle"></i> Add Medicine Reminder</h3>

            <form id="add-medicine-form" class="medicine-form">
                @csrf
                <div class="form-group">
                    <label>Medicine Name</label>
                    <input type="text" name="name" id="inp-name" placeholder="e.g. Paracetamol" required>
                </div>
                <div class="form-group">
                    <label>Dosage</label>
                    <input type="text" name="dosage" id="inp-dosage" placeholder="e.g. 500mg">
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Reminder Time</label>
                        <input type="time" name="reminder_time" id="inp-time" required>
                    </div>
                    <div class="form-group">
                        <label>Audio Track # <small>(DFPlayer SD card)</small></label>
                        <input type="number" name="audio_track" id="inp-track" min="1" max="99" value="1" required>
                    </div>
                </div>
                <div class="form-group">
                    <label>Notes</label>
                    <textarea name="notes" id="inp-notes" rows="2" placeholder="Optional: take with food, etc."></textarea>
                </div>
                <div class="form-group">
                    <label class="checkbox-label">
                        <input type="checkbox" name="is_active" id="inp-active" checked>
                        Active (will trigger speaker reminder)
                    </label>
                </div>
                <button type="submit" class="btn-primary" id="submit-btn">
                    <i data-lucide="plus"></i> Add Medicine
                </button>
            </form>

            <div class="audio-guide">
                <h4>🔊 DFPlayer SD Card Setup</h4>
                <p>Name your MP3 files as:</p>
                <div class="file-list">
                    <code>001.mp3</code> → "Time for Paracetamol"<br>
                    <code>002.mp3</code> → "Time for Metformin"<br>
                    <code>003.mp3</code> → "Time for Vitamin D"<br>
                    <small>...and so on up to 099.mp3</small>
                </div>
                <p>Place files in the <strong>MP3</strong> folder on the SD card root.</p>
            </div>
        </div>

        {{-- ===== MEDICINE LIST ===== --}}
        <div class="medicines-right">
            <div class="form-card">
                <h3><i data-lucide="list"></i> Scheduled Medicines</h3>

                @if($medicines->isEmpty())
                    <div class="empty-state">
                        <i data-lucide="pill" style="width:48px;height:48px;opacity:0.3"></i>
                        <p>No medicines added yet. Use the form on the left to add the first one.</p>
                    </div>
                @else
                    <div id="medicines-table-container">
                        <table class="medicines-table">
                            <thead>
                                <tr>
                                    <th>Time</th>
                                    <th>Medicine</th>
                                    <th>Dosage</th>
                                    <th>Track</th>
                                    <th>Status</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody id="medicines-tbody">
                                @foreach($medicines as $med)
                                    <tr id="med-row-{{ $med->id }}">
                                        <td><span class="time-badge">{{ $med->formatted_time }}</span></td>
                                        <td><strong>{{ $med->name }}</strong>
                                            @if($med->notes)
                                                <br><small class="text-muted">{{ $med->notes }}</small>
                                            @endif
                                        </td>
                                        <td>{{ $med->dosage ?? '—' }}</td>
                                        <td><span class="track-badge">🔊 {{ $med->audio_track }}</span></td>
                                        <td>
                                            <label class="toggle">
                                                <input type="checkbox"
                                                    {{ $med->is_active ? 'checked' : '' }}
                                                    onchange="toggleMedicine({{ $med->id }}, this.checked)">
                                                <span class="toggle-slider"></span>
                                            </label>
                                        </td>
                                        <td>
                                            <button class="btn-icon btn-delete" onclick="deleteMedicine({{ $med->id }})">
                                                <i data-lucide="trash-2"></i>
                                            </button>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>

            {{-- Recent Announcement Logs --}}
            <div class="form-card" style="margin-top:1.5rem">
                <h3><i data-lucide="history"></i> Announcement History</h3>
                @if($recentLogs->isEmpty())
                    <p class="text-muted">No announcements yet.</p>
                @else
                    <table class="medicines-table">
                        <thead><tr><th>Medicine</th><th>Announced</th></tr></thead>
                        <tbody>
                            @foreach($recentLogs as $log)
                                <tr>
                                    <td><strong>{{ $log->medicine->name ?? 'Deleted' }}</strong>
                                        @if($log->medicine && $log->medicine->dosage)
                                            <small class="text-muted"> — {{ $log->medicine->dosage }}</small>
                                        @endif
                                    </td>
                                    <td>
                                        <span class="time-badge">{{ $log->announced_at->format('h:i A') }}</span>
                                        <br><small class="text-muted">{{ $log->announced_at->diffForHumans() }}</small>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </div>
        </div>

    </div>

@endsection

@section('scripts')
    <script>
    // Add medicine via AJAX
    document.getElementById('add-medicine-form').addEventListener('submit', async function(e) {
        e.preventDefault();
        const btn = document.getElementById('submit-btn');
        btn.disabled = true;
        btn.innerHTML = '<i data-lucide="loader"></i> Saving...';
        lucide.createIcons();

        const data = {
            name:          document.getElementById('inp-name').value,
            dosage:        document.getElementById('inp-dosage').value,
            reminder_time: document.getElementById('inp-time').value,
            audio_track:   parseInt(document.getElementById('inp-track').value),
            is_active:     document.getElementById('inp-active').checked,
            notes:         document.getElementById('inp-notes').value,
        };

        try {
            const res = await fetch('/api/medicines', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': CSRF_TOKEN,
                    'Accept': 'application/json',
                },
                body: JSON.stringify(data),
            });
            if (res.ok) {
                window.location.reload();
            } else {
                const err = await res.json();
                alert('Error: ' + JSON.stringify(err.errors || err.message));
            }
        } catch(e) {
            alert('Network error');
        } finally {
            btn.disabled = false;
            btn.innerHTML = '<i data-lucide="plus"></i> Add Medicine';
            lucide.createIcons();
        }
    });

    async function deleteMedicine(id) {
        if (!confirm('Delete this medicine reminder?')) return;
        const res = await fetch(`/api/medicines/${id}`, {
            method: 'DELETE',
            headers: { 'X-CSRF-TOKEN': CSRF_TOKEN, 'Accept': 'application/json' },
        });
        if (res.ok) {
            document.getElementById(`med-row-${id}`)?.remove();
        }
    }

    async function toggleMedicine(id, isActive) {
        await fetch(`/api/medicines/${id}`, {
            method: 'PUT',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': CSRF_TOKEN,
                'Accept': 'application/json',
            },
            body: JSON.stringify({ is_active: isActive }),
        });
    }
    </script>
@endsection
