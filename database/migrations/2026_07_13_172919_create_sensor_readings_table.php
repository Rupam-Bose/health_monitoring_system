<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('sensor_readings', function (Blueprint $table) {
            $table->id();
            $table->integer('heart_rate')->default(0)->comment('bpm');
            $table->integer('spo2')->default(0)->comment('percentage 0-100');
            $table->float('body_temp')->default(0)->comment('Celsius');
            $table->float('room_temp')->default(0)->comment('Celsius');
            $table->float('humidity')->default(0)->comment('percentage');
            $table->integer('gas_level')->default(0)->comment('ADC raw value 0-4095');
            $table->boolean('gas_alert')->default(false);
            $table->boolean('fall_detected')->default(false);
            $table->boolean('fan_active')->default(false);
            $table->boolean('window_open')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sensor_readings');
    }
};
