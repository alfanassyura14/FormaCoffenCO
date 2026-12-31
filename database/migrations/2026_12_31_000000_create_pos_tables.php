<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Waktu disimpan sebagai teks jam toko (YYYY-MM-DDTHH:MM:SS), jadi laporan harian tidak bergeser karena zona waktu. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $t) {
            $t->string('key', 40)->primary();
            $t->string('value', 200);
        });
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('username', 30)->unique();
            $t->string('name', 60);
            $t->string('role', 10);
            $t->string('password');
            $t->boolean('active')->default(true);
        });
        Schema::create('sessions', function (Blueprint $t) {
            $t->string('id')->primary();
            $t->foreignId('user_id')->nullable()->index();
            $t->string('ip_address', 45)->nullable();
            $t->text('user_agent')->nullable();
            $t->longText('payload');
            $t->integer('last_activity')->index();
        });

        Schema::create('categories', function (Blueprint $t) {
            $t->id();
            $t->string('name', 40)->unique();
            $t->integer('sort')->default(0);
        });
        Schema::create('menu_items', function (Blueprint $t) {
            $t->id();
            $t->string('name', 80);
            $t->foreignId('category_id')->constrained();
            $t->bigInteger('price');
            $t->string('station', 10)->default('bar');
            $t->boolean('active')->default(true);
            $t->boolean('deleted')->default(false);
            $t->string('art', 40)->default('minuman');
            $t->string('photo', 20)->nullable();
        });
        // Foto unggahan ikut tersimpan di database supaya ikut tercadangkan.
        Schema::create('menu_photos', function (Blueprint $t) {
            $t->foreignId('menu_id')->primary()->constrained('menu_items');
            $t->string('type', 20);
        });
        DB::statement('ALTER TABLE menu_photos ADD COLUMN data MEDIUMBLOB NOT NULL');

        // value = jumlah semua stock_moves.value, cost = harga rata-rata per satuan
        Schema::create('ingredients', function (Blueprint $t) {
            $t->id();
            $t->string('name', 80);
            $t->string('unit', 20);
            $t->double('qty')->default(0);
            $t->double('min_qty')->default(0);
            $t->double('cost')->default(0);
            $t->bigInteger('value')->default(0);
            $t->boolean('deleted')->default(false);
        });
        Schema::create('recipes', function (Blueprint $t) {
            $t->foreignId('menu_id')->constrained('menu_items');
            $t->foreignId('ingredient_id')->constrained();
            $t->double('qty');
            $t->primary(['menu_id', 'ingredient_id']);
        });
        // Pilihan menu (ukuran, suhu, tambahan). kind: one = wajib pilih satu, many = boleh beberapa atau tidak sama sekali
        Schema::create('option_groups', function (Blueprint $t) {
            $t->id();
            $t->string('name', 40);
            $t->string('kind', 10);
        });
        Schema::create('options', function (Blueprint $t) {
            $t->id();
            $t->foreignId('group_id')->constrained('option_groups');
            $t->string('name', 40);
            $t->bigInteger('price')->default(0);
            $t->integer('sort')->default(0);
        });
        // qty ditambahkan ke resep menu; minus = mengurangi
        Schema::create('option_recipes', function (Blueprint $t) {
            $t->foreignId('option_id')->constrained();
            $t->foreignId('ingredient_id')->constrained();
            $t->double('qty');
            $t->primary(['option_id', 'ingredient_id']);
        });
        Schema::create('menu_groups', function (Blueprint $t) {
            $t->foreignId('menu_id')->constrained('menu_items');
            $t->foreignId('group_id')->constrained('option_groups');
            $t->primary(['menu_id', 'group_id']);
        });

        Schema::create('tables', function (Blueprint $t) {
            $t->integer('n')->primary();
            foreach (['x', 'y', 'w', 'r', 'seats'] as $c) {
                $t->integer($c);
            }
            $t->string('held_name', 60)->nullable();
            $t->string('held_time', 5)->nullable();
            $t->integer('held_pax')->nullable();
        });
        // closed_at kosong = masih buka. expected dan counted dikunci saat tutup.
        // counts = nontunai saat tutup: { QRIS: { expected, counted }, ... }
        Schema::create('shifts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained();
            $t->string('cashier', 60);
            $t->string('opened_at', 19)->index();
            $t->bigInteger('opening');
            $t->string('closed_at', 19)->nullable();
            $t->string('closed_by', 60)->nullable();
            $t->bigInteger('expected')->nullable();
            $t->bigInteger('counted')->nullable();
            $t->string('counts', 1000)->default('{}');
            $t->string('note', 200)->default('');
        });
        Schema::create('orders', function (Blueprint $t) {
            $t->id();
            $t->string('code', 20)->unique();
            $t->string('type', 10);
            $t->integer('table_n')->nullable();
            $t->foreign('table_n')->references('n')->on('tables');
            $t->string('customer', 60)->default('');
            $t->string('cashier', 60)->default('');
            $t->foreignId('shift_id')->nullable()->constrained();
            $t->string('key', 64)->nullable()->unique();
            $t->string('status', 10)->default('paid');
            $t->boolean('seated')->default(false)->index();
            $t->string('paid_at', 19)->index();
            $t->string('voided_at', 19)->nullable()->index();
            $t->string('void_reason', 200)->nullable();
            foreach (['subtotal', 'discount', 'tax', 'total', 'cogs'] as $c) {
                $t->bigInteger($c)->default(0);
            }
            $t->string('method', 20)->nullable();
            $t->bigInteger('received')->nullable();
            $t->bigInteger('change')->nullable();
        });
        Schema::create('order_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained();
            $t->foreignId('menu_id')->constrained('menu_items');
            $t->string('name', 80);
            $t->bigInteger('price');
            $t->text('options'); // salinan nama dan harga pilihan saat dijual
            $t->integer('qty');
            $t->string('note', 200)->default('');
            $t->string('station', 10);
            $t->string('sent_at', 19);
            $t->string('done_at', 19)->nullable()->index();
            $t->bigInteger('cogs')->default(0);
        });
        Schema::create('stock_moves', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ingredient_id')->constrained();
            $t->string('type', 10);
            $t->double('qty');
            $t->bigInteger('value');
            $t->foreignId('order_id')->nullable()->index();
            $t->foreignId('cash_id')->nullable();
            $t->text('note');
            $t->string('at', 19)->index();
        });
        Schema::create('cash', function (Blueprint $t) {
            $t->id();
            $t->string('at', 19)->index();
            $t->string('kind', 5);
            $t->string('category', 40);
            $t->string('account', 10);
            $t->bigInteger('amount');
            $t->text('note');
            $t->string('source', 20)->default('manual');
            $t->foreignId('order_id')->nullable()->index();
            $t->string('pair', 60)->nullable()->index();
            $t->foreignId('shift_id')->nullable()->constrained();
        });
    }

    public function down(): void
    {
        foreach (['cash', 'stock_moves', 'order_items', 'orders', 'shifts', 'tables', 'menu_groups', 'option_recipes', 'options', 'option_groups', 'recipes', 'ingredients', 'menu_photos', 'menu_items', 'categories', 'sessions', 'users', 'settings'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
