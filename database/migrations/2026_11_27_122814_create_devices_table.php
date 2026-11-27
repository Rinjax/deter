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
        Schema::create('devices', function (Blueprint $table) {
            $table->id();
            $table->string('device_id', 32)->unique();
            $table->string('name');
            $table->decimal('latitude', 9, 6);
            $table->decimal('longitude', 9, 6);
            $table->smallInteger('elevation_meters')->nullable();

            $table->string('status', 16)->default('offline');
            $table->string('status_session', 64)->nullable();
            $table->dateTime('status_changed_at')->nullable();
            $table->dateTime('last_seen_at')->nullable();

            $table->unsignedTinyInteger('battery_percent')->nullable();
            $table->smallInteger('rssi_dbm')->nullable();
            $table->string('firmware', 32)->nullable();
            $table->unsignedInteger('uptime_seconds')->nullable();
            $table->dateTime('health_reported_at')->nullable();

            $table->datetimes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('devices');
    }
};
