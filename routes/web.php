<?php

use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\MedicineController;
use App\Http\Controllers\Api\SensorController;

Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
Route::get('/medicines', [DashboardController::class, 'medicines'])->name('medicines');
