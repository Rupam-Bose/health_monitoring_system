<?php

namespace App\Http\Controllers;

use App\Models\Medicine;
use App\Models\MedicineLog;
use App\Models\SensorReading;

class DashboardController extends Controller
{
    public function index()
    {
        $latest = SensorReading::latest()->first();
        $medicines = Medicine::orderBy('reminder_time')->get();
        $recentLogs = MedicineLog::with('medicine')->latest()->limit(10)->get();

        // Last 24 hours alert counts
        $alertCounts = [
            'gas_alerts' => SensorReading::where('gas_alert', true)
                ->where('created_at', '>=', now()->subHours(24))->count(),
            'falls' => SensorReading::where('fall_detected', true)
                ->where('created_at', '>=', now()->subHours(24))->count(),
        ];

        return view('dashboard', compact('latest', 'medicines', 'recentLogs', 'alertCounts'));
    }

    public function medicines()
    {
        $medicines = Medicine::orderBy('reminder_time')->get();
        $recentLogs = MedicineLog::with('medicine')->latest()->limit(20)->get();
        return view('medicines', compact('medicines', 'recentLogs'));
    }
}
