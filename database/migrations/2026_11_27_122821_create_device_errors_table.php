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
        Schema::create('device_errors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('device_id')->constrained()->cascadeOnDelete();
            $table->dateTime('occurred_at');
            $table->dateTime('received_at');
            $table->string('severity', 16);
            $table->string('code', 64);
            $table->string('sensor', 32)->nullable();
            $table->string('message')->nullable();

            // ensure only one entry per event/communication
            $table->unique(['device_id', 'occurred_at', 'code']);
            $table->index('occurred_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('device_errors');
    }
};
