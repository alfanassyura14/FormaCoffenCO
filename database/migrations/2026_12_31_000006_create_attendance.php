<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const NEW = ['absen', 'jadwal', 'cuti'];

    public function up(): void
    {
        // Ciri wajah berupa deretan angka, bukan foto. Dipisah dari users supaya tidak ikut terkirim bersama data akun.
        Schema::create('faces', function (Blueprint $t) {
            $t->foreignId('user_id')->primary();
            $t->text('data');
            $t->string('at', 19);
            $t->string('by', 60);
        });
        // start dan end menyalin jadwal saat absen, supaya jadwal yang diubah belakangan tidak mengubah riwayat.
        Schema::create('attendances', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->index();
            $t->string('name', 60);
            $t->string('date', 10)->index();
            $t->string('start', 5)->nullable();
            $t->string('end', 5)->nullable();
            foreach (['in', 'out'] as $k) {
                $t->string("{$k}_at", 19)->nullable();
                $t->integer("{$k}_distance")->nullable(); // meter dari kafe
                $t->double("{$k}_score")->nullable(); // jarak wajah, makin kecil makin mirip
            }
            $t->unique(['user_id', 'date']);
        });
        Schema::create('attendance_photos', function (Blueprint $t) {
            $t->foreignId('attendance_id');
            $t->string('kind', 3);
            $t->string('at', 19)->index();
            $t->primary(['attendance_id', 'kind']);
        });
        DB::statement('ALTER TABLE attendance_photos ADD COLUMN data MEDIUMBLOB NOT NULL');
        Schema::create('schedules', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id');
            $t->string('date', 10)->index();
            $t->string('start', 5);
            $t->string('end', 5);
            $t->string('note', 60)->default('');
            $t->unique(['user_id', 'date']);
        });
        // status: menunggu, disetujui, ditolak, batal
        Schema::create('leaves', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->index();
            $t->string('requested_by', 60);
            $t->string('requested_at', 19);
            $t->string('type', 10);
            $t->string('date_from', 10);
            $t->string('date_to', 10);
            $t->string('reason', 200);
            $t->string('status', 10)->default('menunggu')->index();
            $t->string('decided_by', 60)->nullable();
            $t->string('decided_at', 19)->nullable();
            $t->string('note', 200)->default('');
        });
        // Semua karyawan perlu absen, jadi semua akun mendapat ketiga menunya.
        foreach (DB::table('users')->whereNotNull('menus')->get(['id', 'menus']) as $u) {
            DB::table('users')->where('id', $u->id)->update(['menus' => json_encode(array_values(array_unique([...(json_decode($u->menus, true) ?: []), ...self::NEW])))]);
        }
    }

    public function down(): void
    {
        foreach (['leaves', 'schedules', 'attendance_photos', 'attendances', 'faces'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
