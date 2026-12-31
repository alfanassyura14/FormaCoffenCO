<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Jam kerja yang dipakai di jadwal. Tabel shifts adalah shift laci kasir.
        Schema::create('work_shifts', function (Blueprint $t) {
            $t->id();
            $t->string('name', 60);
            $t->string('start', 5);
            $t->string('end', 5);
        });
        // note, start, dan end menyalin shift-nya, supaya jadwal lama tidak ikut berubah. off = libur.
        Schema::table('schedules', function (Blueprint $t) {
            $t->foreignId('shift_id')->nullable()->index();
            $t->boolean('off')->default(false);
            $t->string('start', 5)->nullable()->change();
            $t->string('end', 5)->nullable()->change();
        });
    }

    public function down(): void
    {
        DB::table('schedules')->where('off', true)->delete();
        Schema::table('schedules', function (Blueprint $t) {
            $t->dropColumn(['shift_id', 'off']);
            $t->string('start', 5)->nullable(false)->change();
            $t->string('end', 5)->nullable(false)->change();
        });
        Schema::dropIfExists('work_shifts');
    }
};
