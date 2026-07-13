<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('medicines', function (Blueprint $table) {
            $table->id();
            $table->string('name');                     // e.g. "Paracetamol"
            $table->string('dosage')->nullable();        // e.g. "500mg"
            $table->time('reminder_time');               // e.g. "08:00:00"
            $table->integer('audio_track')->default(1);  // DFPlayer track number
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('medicine_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('medicine_id')->constrained()->onDelete('cascade');
            $table->timestamp('announced_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('medicine_logs');
        Schema::dropIfExists('medicines');
    }
};
