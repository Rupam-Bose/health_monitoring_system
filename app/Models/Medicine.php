<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Medicine extends Model
{
    protected $fillable = [
        'name',
        'dosage',
        'reminder_time',
        'audio_track',
        'is_active',
        'notes',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function logs(): HasMany
    {
        return $this->hasMany(MedicineLog::class);
    }

    /**
     * Check if this medicine is due within the next minute
     */
    public function isDueNow(): bool
    {
        $now = now()->format('H:i');
        $reminderTime = substr($this->reminder_time, 0, 5); // "HH:MM"
        return $now === $reminderTime;
    }

    /**
     * Formatted reminder time for display
     */
    public function getFormattedTimeAttribute(): string
    {
        return date('h:i A', strtotime($this->reminder_time));
    }
}
