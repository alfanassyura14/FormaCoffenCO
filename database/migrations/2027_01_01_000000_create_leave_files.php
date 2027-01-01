<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Disimpan di database, bukan di folder publik: isinya bisa surat dokter, dan jadi ikut tercadangkan.
        Schema::create('leave_files', function (Blueprint $t) {
            $t->id();
            $t->foreignId('leave_id')->index();
            $t->string('name', 100);
            $t->string('type', 40);
            $t->integer('size');
        });
        DB::statement('ALTER TABLE leave_files ADD COLUMN data MEDIUMBLOB NOT NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('leave_files');
    }
};
