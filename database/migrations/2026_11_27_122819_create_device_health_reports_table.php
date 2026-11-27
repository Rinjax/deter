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
        Schema::create('device_health_reports', function (Blueprint $table) {
            $table->foreignId('device_id')->constrained()->cascadeOnDelete();
            $table->dateTime('reported_at');
            $table->dateTime('received_at');
            $table->unsignedTinyInteger('battery_percent')->nullable();
            $table->smallInteger('rssi_dbm')->nullable();
            $table->string('firmware', 32)->nullable();
            $table->unsignedInteger('uptime_seconds')->nullable();

            $table->primary(['device_id', 'reported_at']);
            $table->index('reported_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('device_health_reports');
    }
};
