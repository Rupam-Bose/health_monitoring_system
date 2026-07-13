<?php

use App\Http\Controllers\Api\MedicineController;
use App\Http\Controllers\Api\SensorController;
use Illuminate\Support\Facades\Route;

// ── Sensor data (from ESP32) ────────────────────────────────────
Route::post('/sensor-data',        [SensorController::class, 'store']);
Route::get('/sensor-data',         [SensorController::class, 'index']);
Route::get('/sensor-data/latest',  [SensorController::class, 'latest']);
Route::get('/sensor-data/summary', [SensorController::class, 'summary']);

// ── Medicine reminders ──────────────────────────────────────────
Route::get('/medicines',              [MedicineController::class, 'index']);
Route::post('/medicines',             [MedicineController::class, 'store']);
Route::put('/medicines/{medicine}',   [MedicineController::class, 'update']);
Route::delete('/medicines/{medicine}',[MedicineController::class, 'destroy']);

// ESP32 polls this every 60 s to get medicines due right now
Route::get('/medicines/due',  [MedicineController::class, 'due']);
Route::get('/medicines/logs', [MedicineController::class, 'logs']);
