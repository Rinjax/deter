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
        Schema::create('alerts', function (Blueprint $table) {
            $table->id();
            // Null for system alerts (e.g. queue lag), which aren't about one device.
            $table->foreignId('device_id')->nullable()->constrained()->cascadeOnDelete();
            // Not `check`: that's a reserved word in MySQL.
            $table->string('check_name', 64);
            $table->string('severity', 16);
            $table->string('status', 16);

            // "{device_id}:{check_name}" while open, null once resolved. MySQL has no
            // "unique where status = open" index; nulls never collide, so this gives
            // at most one open alert per device and check.
            $table->string('open_key', 100)->nullable()->unique();

            // All three are the listener's received time of a message, never the device's `ts`.
            $table->dateTime('opened_at');
            $table->dateTime('last_failed_at');
            $table->dateTime('last_evaluated_at');

            $table->unsignedInteger('failure_count');
            $table->unsignedSmallInteger('consecutive_passes');
            // The latest failing value and the threshold at the time, since config can change later.
            $table->decimal('measured_value', 12, 2)->nullable();
            $table->decimal('threshold', 12, 2)->nullable();
            $table->dateTime('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'opened_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('alerts');
    }
};
