<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/** Pasangan dari pos:demo --utama. */
class HapusDemo extends Command
{
    protected $signature = 'pos:hapus-demo {--force : Tanpa bertanya}';

    protected $description = 'Kosongkan semua transaksi dan hapus akun contoh dari database utama';

    public function handle(): int
    {
        $this->warn('SEMUA transaksi, purchase order, shift, catatan kas, dan riwayat stok di '.DB::getDatabaseName().' akan dihapus, termasuk yang asli ('.DB::table('orders')->count().' pesanan).');
        $this->line('Stok kembali ke stok awal. Menu, varian, supplier, setelan, dan akun asli tetap ada.');
        if (! $this->option('force') && ! $this->confirm('Lanjutkan?')) {
            return self::FAILURE;
        }
        if ($this->call('pos:backup') !== self::SUCCESS) {
            return self::FAILURE;
        }
        DB::transaction(function () {
            foreach (['cash', 'refunds', 'order_items', 'orders', 'shifts', 'purchase_items', 'purchases'] as $table) {
                DB::table($table)->delete();
            }
            DB::table('stock_moves')->where('type', '<>', 'awal')->delete();
            foreach (DB::table('ingredients')->get() as $i) {
                $first = DB::table('stock_moves')->where('ingredient_id', $i->id);
                [$qty, $value] = [(float) $first->sum('qty'), (int) $first->sum('value')];
                DB::table('ingredients')->where('id', $i->id)->update(['qty' => $qty, 'value' => $value, 'cost' => $qty > 0 ? $value / $qty : $i->cost]);
            }
            DB::table('suppliers')->whereIn('name', array_keys(Demo::SUPPLIERS))->delete();
            // Akun contoh yang password-nya sudah diganti berarti dipakai sungguhan, jadi dibiarkan.
            foreach ([...config('pos.demo_users'), ...Demo::STAFF] as $u) {
                $user = User::firstWhere('username', $u['username']);
                if ($user && ! $user->isAdmin() && Hash::check($u['password'], $user->password)) {
                    DB::table('sessions')->where('user_id', $user->id)->delete();
                    DB::table('attendance_photos')->whereIn('attendance_id', DB::table('attendances')->where('user_id', $user->id)->select('id'))->delete();
                    DB::table('leave_files')->whereIn('leave_id', DB::table('leaves')->where('user_id', $user->id)->select('id'))->delete();
                    foreach (['faces', 'attendances', 'schedules', 'leaves'] as $table) {
                        DB::table($table)->where('user_id', $user->id)->delete();
                    }
                    $user->delete();
                }
            }
        });
        $this->info('Data contoh sudah dihapus.');

        return self::SUCCESS;
    }
}
