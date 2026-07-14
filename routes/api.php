<?php

use App\Http\Controllers\Api\SensorController;
use App\Http\Controllers\Api\MedicineController;


Route::post(
    '/sensor-data',
    [SensorController::class, 'store']
);


Route::get(
    '/sensor-data/latest',
    [SensorController::class, 'latest']
);


Route::get(
    '/sensor-data',
    [SensorController::class, 'index']
);


Route::get(
    '/sensor-data/summary',
    [SensorController::class, 'summary']
);



Route::get(
    '/medicines/due',
    [MedicineController::class, 'due']
);