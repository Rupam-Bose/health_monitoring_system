<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Medicine;
use App\Models\MedicineLog;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class MedicineController extends Controller
{
    /**
     * GET /api/medicines
     * List all medicines
     */
    public function index(): JsonResponse
    {
        return response()->json(Medicine::orderBy('reminder_time')->get());
    }

    /**
     * POST /api/medicines
     * Create a new medicine reminder
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'dosage' => 'nullable|string|max:50',
            'reminder_time' => 'required|date_format:H:i',
            'audio_track' => 'required|integer|min:1|max:99',
            'is_active' => 'sometimes|boolean',
            'notes' => 'nullable|string|max:500',
        ]);

        $medicine = Medicine::create($validated);

        return response()->json($medicine, 201);
    }

    /**
     * PUT /api/medicines/{id}
     * Update a medicine
     */
    public function update(Request $request, Medicine $medicine): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'sometimes|string|max:100',
            'dosage' => 'nullable|string|max:50',
            'reminder_time' => 'sometimes|date_format:H:i',
            'audio_track' => 'sometimes|integer|min:1|max:99',
            'is_active' => 'sometimes|boolean',
            'notes' => 'nullable|string|max:500',
        ]);

        $medicine->update($validated);

        return response()->json($medicine);
    }

    /**
     * DELETE /api/medicines/{id}
     */
    public function destroy(Medicine $medicine): JsonResponse
    {
        $medicine->delete();
        return response()->json(['message' => 'Deleted']);
    }

    /**
     * GET /api/medicines/due
     * Called by ESP32 every minute — returns medicines due right now
     * Also logs the announcement to prevent duplicates
     */
    public function due(): JsonResponse
    {
        $now = now()->format('H:i');
        $windowStart = now()->subMinute()->format('H:i:s');
        $windowEnd = now()->format('H:i:s');

        $dueMedicines = Medicine::where('is_active', true)
            ->whereTime('reminder_time', '>=', $windowStart)
            ->whereTime('reminder_time', '<=', $windowEnd)
            ->get()
            ->filter(function (Medicine $med) {
                // Check if already announced in the last 2 minutes to avoid duplicates
                $recentLog = MedicineLog::where('medicine_id', $med->id)
                    ->where('announced_at', '>=', now()->subMinutes(2))
                    ->exists();
                return !$recentLog;
            });

        // Log announcements
        foreach ($dueMedicines as $med) {
            MedicineLog::create([
                'medicine_id' => $med->id,
                'announced_at' => now(),
            ]);
        }

        return response()->json($dueMedicines->values());
    }

    /**
     * GET /api/medicines/logs
     * Recent announcement history
     */
    public function logs(): JsonResponse
    {
        $logs = MedicineLog::with('medicine')
            ->latest()
            ->limit(20)
            ->get();

        return response()->json($logs);
    }
}
