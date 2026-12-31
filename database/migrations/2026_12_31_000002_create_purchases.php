<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $t) {
            $t->id();
            $t->string('name', 80);
            $t->boolean('deleted')->default(false);
        });
        // status: dipesan (belum menyentuh stok dan kas), diterima, batal
        Schema::create('purchases', function (Blueprint $t) {
            $t->id();
            $t->string('code', 20)->unique();
            $t->foreignId('supplier_id')->constrained();
            $t->string('status', 10)->default('dipesan')->index();
            $t->string('ordered_at', 19);
            $t->string('ordered_by', 60);
            $t->string('received_at', 19)->nullable();
            $t->string('account', 10)->nullable();
            $t->foreignId('cash_id')->nullable();
            $t->string('note', 200)->default('');
        });
        // got_* = yang benar-benar datang dan dibayar, diisi saat barang diterima
        Schema::create('purchase_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('purchase_id')->constrained();
            $t->foreignId('ingredient_id')->constrained();
            $t->double('qty');
            $t->bigInteger('total');
            $t->double('got_qty')->nullable();
            $t->bigInteger('got_total')->nullable();
            $t->unique(['purchase_id', 'ingredient_id']);
        });
        Schema::table('stock_moves', fn (Blueprint $t) => $t->foreignId('purchase_id')->nullable()->index());
    }

    public function down(): void
    {
        Schema::table('stock_moves', fn (Blueprint $t) => $t->dropColumn('purchase_id'));
        foreach (['purchase_items', 'purchases', 'suppliers'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
