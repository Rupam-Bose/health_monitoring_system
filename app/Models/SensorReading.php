<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SensorReading extends Model
{
    protected $fillable = [
        'heart_rate',
        'spo2',
        'body_temp',
        'room_temp',
        'humidity',
        'gas_level',
        'gas_alert',
        'fall_detected',
        'fan_active',
        'window_open',
    ];

    protected $casts = [
        'gas_alert' => 'boolean',
        'fall_detected' => 'boolean',
        'fan_active' => 'boolean',
        'window_open' => 'boolean',
        'body_temp' => 'float',
        'room_temp' => 'float',
        'humidity' => 'float',
    ];

    /**
     * Get status label for heart rate
     */
    public function getHeartRateStatusAttribute(): string
    {
        return match (true) {
            $this->heart_rate === 0 => 'No reading',
            $this->heart_rate < 60 => 'Low (Bradycardia)',
            $this->heart_rate <= 100 => 'Normal',
            $this->heart_rate <= 120 => 'Elevated',
            default => 'High (Tachycardia)',
        };
    }

    /**
     * Get status label for SpO2
     */
    public function getSpo2StatusAttribute(): string
    {
        return match (true) {
            $this->spo2 === 0 => 'No reading',
            $this->spo2 >= 95 => 'Normal',
            $this->spo2 >= 90 => 'Low',
            default => 'Critical',
        };
    }

    /**
     * Get status for body temperature
     */
    public function getBodyTempStatusAttribute(): string
    {
        return match (true) {
            $this->body_temp === 0.0 => 'No reading',
            $this->body_temp < 35.0 => 'Hypothermia',
            $this->body_temp <= 37.5 => 'Normal',
            $this->body_temp <= 38.5 => 'Fever',
            default => 'High Fever',
        };
    }
}
