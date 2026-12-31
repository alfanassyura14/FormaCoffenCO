<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // status: menunggu (belum menyentuh kas dan stok), disetujui, ditolak
        Schema::create('refunds', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained();
            $t->string('status', 10)->default('menunggu')->index();
            $t->string('reason', 200);
            $t->boolean('restock');
            $t->foreignId('user_id')->index();
            $t->string('requested_by', 60);
            $t->string('requested_at', 19);
            $t->string('decided_by', 60)->nullable();
            $t->string('decided_at', 19)->nullable();
            $t->string('note', 200)->default('');
        });
        // Akun yang melayani kasir atau bisa membatalkan transaksi di Laporan mendapat menu Refund.
        foreach (DB::table('users')->whereNotNull('menus')->get(['id', 'menus']) as $u) {
            $menus = json_decode($u->menus, true) ?: [];
            if (array_intersect(['kasir', 'laporan'], $menus) && ! in_array('refund', $menus, true)) {
                DB::table('users')->where('id', $u->id)->update(['menus' => json_encode([...$menus, 'refund'])]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('refunds');
    }
};
