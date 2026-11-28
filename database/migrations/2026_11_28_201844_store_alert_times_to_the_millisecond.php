<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stores alert times to the millisecond, like the listener's received time. To the
 * second, two different messages received in the same second looked like a repeat of
 * one, and the second was ignored. All the alert's times change together, since the
 * Alert model writes every date in one format.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->setPrecision(3);
    }

    public function down(): void
    {
        $this->setPrecision(0);
    }

    private function setPrecision(int $precision): void
    {
        Schema::table('alerts', function (Blueprint $table) use ($precision) {
            $table->dateTime('opened_at', $precision)->change();
            $table->dateTime('last_failed_at', $precision)->change();
            $table->dateTime('last_evaluated_at', $precision)->change();
            $table->dateTime('resolved_at', $precision)->nullable()->change();
            $table->timestamp('created_at', $precision)->nullable()->change();
            $table->timestamp('updated_at', $precision)->nullable()->change();
        });
    }
};
