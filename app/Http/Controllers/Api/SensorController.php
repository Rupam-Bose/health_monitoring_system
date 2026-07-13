<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SensorReading;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class SensorController extends Controller
{
    /**
     * POST /api/sensor-data
     * Receive sensor data from ESP32 and store it
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'heart_rate' => 'required|integer|min:0|max:300',
            'spo2' => 'required|integer|min:0|max:100',
            'body_temp' => 'required|numeric|min:0|max:60',
            'room_temp' => 'required|numeric|min:-20|max:80',
            'humidity' => 'required|numeric|min:0|max:100',
            'gas_level' => 'required|integer|min:0|max:4095',
            'gas_alert' => 'required|boolean',
            'fall_detected' => 'required|boolean',
            'fan_active' => 'sometimes|boolean',
            'window_open' => 'sometimes|boolean',
        ]);

        $reading = SensorReading::create($validated);

        return response()->json([
            'success' => true,
            'id' => $reading->id,
            'message' => 'Sensor data stored successfully',
        ], 201);
    }

    /**
     * GET /api/sensor-data/latest
     * Return the most recent sensor reading
     */
    public function latest(): JsonResponse
    {
        $reading = SensorReading::latest()->first();

        if (!$reading) {
            return response()->json(['message' => 'No data yet'], 404);
        }

        return response()->json($reading);
    }

    /**
     * GET /api/sensor-data
     * Return last N readings for charts
     */
    public function index(Request $request): JsonResponse
    {
        $limit = min($request->input('limit', 50), 200);

        $readings = SensorReading::latest()
            ->limit($limit)
            ->get()
            ->reverse()
            ->values();

        return response()->json($readings);
    }

    /**
     * GET /api/sensor-data/summary
     * Return aggregated stats for today
     */
    public function summary(): JsonResponse
    {
        $today = SensorReading::whereDate('created_at', today());

        return response()->json([
            'total_readings' => $today->count(),
            'avg_heart_rate' => round($today->avg('heart_rate')),
            'avg_spo2' => round($today->avg('spo2'), 1),
            'avg_body_temp' => round($today->avg('body_temp'), 1),
            'avg_room_temp' => round($today->avg('room_temp'), 1),
            'avg_humidity' => round($today->avg('humidity'), 1),
            'gas_alerts_today' => $today->where('gas_alert', true)->count(),
            'falls_today' => $today->where('fall_detected', true)->count(),
        ]);
    }
}
