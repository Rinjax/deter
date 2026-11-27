<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('readings', function (Blueprint $table) {
            $table->foreignId('device_id')->constrained()->cascadeOnDelete();
            $table->dateTime('recorded_at');
            $table->dateTime('received_at');
            $table->decimal('temperature_celsius', 4, 1)->nullable();
            $table->decimal('humidity_percent', 4, 1)->nullable();
            $table->decimal('wind_speed_ms', 4, 1)->nullable();
            $table->decimal('wind_gust_ms', 4, 1)->nullable();
            $table->unsignedSmallInteger('wind_direction_deg')->nullable();

            // composite primary key so that index is ordered by device_id, recorded_at for quicker history queries
            $table->primary(['device_id', 'recorded_at']);
            $table->index('recorded_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('readings');
    }
};
