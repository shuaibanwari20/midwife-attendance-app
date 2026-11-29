<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Clock guard (his order 2026-11-29): offline records carry the phone's
 * wall-vs-monotonic drift measured at capture. The server flags records
 * whose clock was moved (drift >= 120s) or whose claimed time is in the
 * future — the office sees a «ساعت مشکوک» chip and decides.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            $table->integer('clock_drift_sec')->nullable();
            $table->boolean('clock_auto')->nullable();
            $table->boolean('clock_suspect')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            $table->dropColumn(['clock_drift_sec', 'clock_auto', 'clock_suspect']);
        });
    }
};
