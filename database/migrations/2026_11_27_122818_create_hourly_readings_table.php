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
        Schema::create('hourly_readings', function (Blueprint $table) {
            $table->foreignId('device_id')->constrained()->cascadeOnDelete();
            $table->dateTime('hour');
            $table->unsignedSmallInteger('reading_count');
            $table->decimal('temperature_celsius_min', 4, 1)->nullable();
            $table->decimal('temperature_celsius_avg', 4, 1)->nullable();
            $table->decimal('temperature_celsius_max', 4, 1)->nullable();
            $table->decimal('humidity_percent_avg', 4, 1)->nullable();
            $table->decimal('wind_speed_ms_avg', 4, 1)->nullable();
            $table->decimal('wind_gust_ms_max', 4, 1)->nullable();
            $table->unsignedSmallInteger('wind_direction_deg_avg')->nullable();

            // composite primary key so that index is ordered by device_id, hour for quicker history queries
            $table->primary(['device_id', 'hour']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('hourly_readings');
    }
};
