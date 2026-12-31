<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\CashService;
use App\Services\LeaveService;
use App\Services\MenuService;
use App\Services\OptionService;
use App\Services\OrderService;
use App\Services\PurchaseService;
use App\Services\RefundService;
use App\Services\ScheduleService;
use App\Services\SettingService;
use App\Services\ShiftService;
use App\Services\StockService;
use App\Services\SupplierService;
use App\Services\UserService;
use App\Support\Database;
use Illuminate\Console\Command;
use Illuminate\Foundation\Console\ServeCommand;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class Demo extends Command
{
    protected $signature = 'pos:demo {--port=8000} {--no-serve : Hanya buat datanya} {--utama : Isi database utama untuk sementara, hapus lagi dengan pos:hapus-demo}';

    protected $description = 'Jalankan aplikasi dengan data contoh 30 hari di database terpisah';

    private const DAYS = 30;

    /** Tambahan selain akun di config, supaya halaman Pengguna dan laporan shift terisi. */
    public const STAFF = [
        ['username' => 'sari', 'password' => 'demo-kasir', 'name' => 'Sari Wulandari', 'role' => 'kasir', 'menus' => ['kasir', 'barista', 'stok', 'po']],
        ['username' => 'budi', 'password' => 'demo-kasir', 'name' => 'Budi Santoso', 'role' => 'kasir', 'active' => false],
    ];

    /** supplier => bahan yang dibeli darinya. Bahan lain dicatat sebagai belanja langsung di Stok. */
    public const SUPPLIERS = [
        'Contoh Roastery' => ['Biji kopi espresso', 'Bubuk matcha', 'Bubuk cokelat', 'Teh hitam', 'Sirup pandan', 'Gula aren cair'],
        'Contoh Susu Segar' => ['Susu segar'],
        'Contoh Kemasan' => ['Gelas & tutup'],
        'Contoh Roti & Kue' => ['Croissant', 'Roti tawar', 'Selai kaya'],
        'Contoh Pasar Segar' => ['Lemon', 'Ayam fillet', 'Telur', 'Beras', 'Sambal', 'Kentang beku'],
    ];

    /** Nomor contoh, bukan nomor sungguhan. */
    public static function phone(string $supplier): string
    {
        return '0800-0000-000'.(array_search($supplier, array_keys(self::SUPPLIERS), true) + 1);
    }

    private const GUESTS = ['Andi', 'Rina', 'Dewi', 'Bagas', 'Putri', 'Fajar', 'Maya', 'Yoga', 'Lestari', 'Dimas'];

    private int $seed = 7;

    public function handle(): int
    {
        if ($this->option('utama')) {
            return $this->fillMain();
        }
        if (! config('pos.demo')) {
            // Dijalankan ulang dengan POS_DEMO aktif, supaya data asli tidak mungkin tersentuh.
            putenv('POS_DEMO=true');
            // Cache config berisi database asli, jadi diabaikan selama demo.
            putenv('APP_CONFIG_CACHE=bootstrap/cache/config-demo.php');
            $args = ['--port='.(int) $this->option('port'), ...($this->option('no-serve') ? ['--no-serve'] : [])];
            passthru(implode(' ', array_map('escapeshellarg', [PHP_BINARY, base_path('artisan'), 'pos:demo', ...$args])), $code);

            return $code;
        }

        $name = Database::ensure();
        if (! str_ends_with($name, '_demo')) {
            $this->error("Database $name bukan database demo.");

            return self::FAILURE;
        }
        $this->line("Menyiapkan data contoh di $name ...");
        $this->callSilently('migrate:fresh', ['--seed' => true, '--force' => true]);
        DB::transaction(fn () => $this->fill());
        Carbon::setTestNow();
        $this->info('Data contoh siap.');
        if ($this->option('no-serve')) {
            return self::SUCCESS;
        }
        array_push(ServeCommand::$passthroughVariables, 'POS_DEMO', 'APP_CONFIG_CACHE');

        return $this->call('serve', ['--port' => $this->option('port')]);
    }

    /** Hanya untuk database yang belum punya transaksi. Akun, menu, dan setelan yang ada tidak diubah. */
    private function fillMain(): int
    {
        foreach (['orders', 'shifts', 'cash', 'option_groups', 'purchases'] as $table) {
            if (DB::table($table)->exists()) {
                $this->error("Dibatalkan: tabel $table sudah berisi data.");

                return self::FAILURE;
            }
        }
        if (DB::table('stock_moves')->where('type', '<>', 'awal')->exists()) {
            $this->error('Dibatalkan: stok sudah pernah diubah.');

            return self::FAILURE;
        }
        if ($this->call('pos:backup') !== self::SUCCESS) {
            return self::FAILURE;
        }
        DB::transaction(fn () => $this->fill());
        Carbon::setTestNow();
        $this->info('Data contoh masuk ke '.DB::getDatabaseName().'. Hapus dengan: php artisan pos:hapus-demo');

        return self::SUCCESS;
    }

    /** Acak tapi selalu sama setiap dijalankan. */
    private function rnd(): float
    {
        return ($this->seed = $this->seed * 16807 % 2147483647) / 2147483647;
    }

    private function pick(array $a): mixed
    {
        return $a[(int) floor($this->rnd() * count($a))];
    }

    /** Jadwal, absen, dan cuti contoh. Hanya di database demo. */
    private function team(Carbon $now, array $people, User $admin): void
    {
        $shifts = app(ScheduleService::class)->saveShifts([['name' => 'Shift 1', 'start' => '08:00', 'end' => '16:00'], ['name' => 'Shift 2', 'start' => '14:00', 'end' => '22:00']]);
        $shift = fn (int $i, int $d) => ['shift_id' => ($s = $shifts[($i + $d) % 2])['id'], 'start' => $s['start'], 'end' => $s['end'], 'note' => $s['name']];
        for ($d = -13; $d <= 7; $d++) {
            $date = $now->copy()->addDays($d);
            foreach ($people as $i => $u) {
                if ($date->dayOfWeek === $i + 1) {
                    DB::table('schedules')->insert(['user_id' => $u->id, 'date' => $date->format('Y-m-d'), 'off' => true]);

                    continue;
                }
                $s = $shift($i, $d + 14);
                DB::table('schedules')->insert(['user_id' => $u->id, 'date' => $date->format('Y-m-d'), ...$s]);
                if ($d < 0 && ! ($i === 1 && $d === -3)) {
                    $at = fn (string $time, int $min) => $date->copy()->setTimeFromTimeString($time)->addMinutes($min)->format('Y-m-d\TH:i:s');
                    DB::table('attendances')->insert([
                        'user_id' => $u->id, 'name' => $u->name, 'date' => $date->format('Y-m-d'), 'start' => $s['start'], 'end' => $s['end'],
                        'in_at' => $at($s['start'], $d % 5 ? -4 - $i : 12), 'in_distance' => 8 + $i, 'in_score' => 0.3, 'out_at' => $at($s['end'], 3), 'out_distance' => 11, 'out_score' => 0.3,
                    ]);
                }
            }
        }
        Carbon::setTestNow($now);
        $leaves = app(LeaveService::class);
        $ask = fn (User $u, string $type, int $from, int $to, string $reason) => $leaves->request(['type' => $type, 'date_from' => $now->copy()->addDays($from)->format('Y-m-d'), 'date_to' => $now->copy()->addDays($to)->format('Y-m-d'), 'reason' => $reason], $u)['id'];
        $leaves->approve($ask($people[1], 'izin', 1, 1, 'Urusan keluarga'), $admin);
        $ask($people[0], 'tahunan', 5, 7, 'Pulang kampung');
    }

    private function fill(): void
    {
        [$orders, $stock, $cash, $shifts, $options] = [app(OrderService::class), app(StockService::class), app(CashService::class), app(ShiftService::class), app(OptionService::class)];
        // Di database utama tidak pernah dibuat akun admin dengan password contoh.
        $users = [...config('pos.demo_users'), ...self::STAFF];
        foreach ($this->option('utama') ? array_filter($users, fn ($u) => $u['role'] === 'kasir') : $users as $u) {
            app(UserService::class)->save(null, $u);
        }
        $refunds = app(RefundService::class);
        $admin = new User(['name' => 'Admin', 'role' => 'admin']);
        [$kasir, $sari] = [User::firstWhere('username', 'kasir'), User::firstWhere('username', 'sari')];
        $this->option('utama') || app(SettingService::class)->save(['name' => 'Pos Cafe', 'address' => 'Jl. Contoh No. 10', 'tax_rate' => 10, 'footer' => 'Terima kasih, sampai jumpa lagi!', 'wifi_name' => 'Contoh WiFi', 'wifi_password' => 'contoh-1234']);
        $now = Carbon::now();
        $start = $now->copy()->subDays(self::DAYS)->setTime(8, 0);
        $firstDay = $start->format('Y-m-d');
        Carbon::setTestNow($start);
        DB::table('stock_moves')->update(['at' => $firstDay.'T07:00:00']);

        $out = fn (string $category, int $amount, string $date, string $note = '') => $cash->add(['kind' => 'out', 'account' => 'Bank', ...compact('category', 'amount', 'date', 'note')]);
        $cash->add(['kind' => 'in', 'category' => 'Modal pemilik', 'account' => 'Bank', 'amount' => 25000000, 'date' => $firstDay, 'note' => 'Modal awal']);
        $cash->transfer(['from' => 'Bank', 'amount' => 1500000, 'date' => $firstDay, 'note' => 'Isi laci kas']);
        $out('Sewa tempat', 4500000, $firstDay, 'Sewa bulan ini');

        $ing = array_column($stock->ingredients(), 'id', 'name');
        $ids = array_column(app(MenuService::class)->list(), 'id', 'name');
        $option = fn (string $name, int $price, array $recipe = []) => ['name' => $name, 'price' => $price, 'recipe' => array_map(fn ($k, $qty) => ['ingredient_id' => $ing[$k], 'qty' => $qty], array_keys($recipe), $recipe)];
        $of = fn (string ...$names) => array_map(fn ($n) => $ids[$n], $names);
        $milky = ['Es Kopi Susu Aren', 'Cappuccino', 'Kopi Pandan', 'Matcha Latte'];
        $options->save(null, ['name' => 'Ukuran', 'kind' => 'one', 'menus' => $of(...$milky), 'options' => [$option('Regular', 0), $option('Large', 6000, ['Susu segar' => 60])]]);
        $options->save(null, ['name' => 'Suhu', 'kind' => 'one', 'menus' => $of('Americano', 'Matcha Latte', 'Teh Lemon'), 'options' => [$option('Es', 0), $option('Panas', 0, ['Gelas & tutup' => -1])]]);
        $options->save(null, ['name' => 'Tambahan', 'kind' => 'many', 'menus' => $of(...[...$milky, 'Americano']), 'options' => [$option('Extra shot', 6000, ['Biji kopi espresso' => 18]), $option('Susu ekstra', 4000, ['Susu segar' => 60]), $option('Gula aren', 3000, ['Gula aren cair' => 25])]]);

        $purchases = app(PurchaseService::class);
        $supplier = array_map(fn ($name) => app(SupplierService::class)->save(null, ['name' => $name, 'phone' => self::phone($name)])['id'], array_combine(array_keys(self::SUPPLIERS), array_keys(self::SUPPLIERS)));
        $order = fn (string $from, array $rows) => $purchases->save(null, ['supplier_id' => $supplier[$from], 'items' => array_map(fn ($i) => ['ingredient_id' => $i['id'], 'qty' => $i['min_qty'] * 3, 'total' => (int) round($i['min_qty'] * 3 * $i['cost'])], $rows)], 'Admin')['id'];

        $menu = app(MenuService::class)->list();
        $groups = array_column($options->groups(), null, 'id');
        $choose = function (array $m) use ($groups) {
            $picked = [];
            foreach ($m['groups'] as $id) {
                if ($groups[$id]['kind'] === 'one' || $this->rnd() < 0.2) {
                    $picked[] = $this->pick($groups[$id]['options'])['id'];
                }
            }

            return $picked;
        };
        $basket = function () use ($menu, $choose) {
            $n = 1 + (int) floor($this->rnd() * 3);

            return array_map(function () use ($menu, $choose) {
                $m = $this->pick($menu);

                return ['menu_id' => $m['id'], 'qty' => $this->rnd() < 0.3 ? 2 : 1, 'options' => $choose($m)];
            }, range(1, $n));
        };
        $drawer = fn () => $cash->balances()[0]['balance'];
        $done = fn (array $o) => $orders->setDone(array_column($o['items'], 'id'), true);

        for ($d = 0; $d <= self::DAYS; $d++) {
            $base = $start->copy()->addDays($d);
            $date = $base->format('Y-m-d');
            $cashier = $d % 2 ? $sari : $kasir; // bergantian; hari ini selalu akun demo kasir
            $n = 14 + (int) floor($this->rnd() * 10) + ($base->isWeekend() ? 10 : 0);
            $times = array_map(fn () => $base->copy()->setTime(8 + (int) floor(($this->rnd() + $this->rnd()) * 6.5), (int) floor($this->rnd() * 60)), range(1, $n));
            $times = array_filter($times, fn ($t) => $t < $now);
            sort($times);
            if ($base <= $now) {
                Carbon::setTestNow($base);
                $shifts->open(['opening' => $drawer()], $cashier);
            }
            foreach (array_values($times) as $i => $t) {
                Carbon::setTestNow($t);
                $done($o = $orders->checkout([
                    'type' => $this->pick(['dine', 'takeaway']), 'customer' => $this->rnd() < 0.6 ? $this->pick(self::GUESTS) : '', 'items' => $basket(),
                    'method' => $this->pick(['Tunai', 'Tunai', 'QRIS', 'QRIS', 'QRIS', 'Kartu', 'Transfer']), 'discount' => $this->rnd() < 0.08 ? 5000 : 0, 'received' => 1000000,
                ], $cashier));
                if ($i === 5 && $d % 5 === 2) {
                    $refund = $refunds->request(['order_id' => $o['id'], 'reason' => $this->pick(['Salah input pesanan', 'Tamu batal memesan']), 'restock' => true], $cashier);
                    $refunds->approve($refund['id'], $admin);
                }
                if ($i === 3 && $d >= self::DAYS - 1) { // kemarin ditolak, hari ini masih menunggu
                    $refund = $refunds->request(['order_id' => $o['id'], 'reason' => 'Tamu komplain rasanya', 'restock' => false], $cashier);
                    $d === self::DAYS || $refunds->reject($refund['id'], ['note' => 'Minuman sudah diganti baru'], $admin);
                }
            }
            if ($d === self::DAYS) {
                break; // shift hari ini masih buka
            }
            Carbon::setTestNow($base->copy()->setTime(21, 30));
            $off = $d % 6 === 3 ? -5000 : ($d % 11 === 7 ? 2000 : 0);
            $noncash = array_column($shifts->list($date, $date)[0]['noncash'], 'expected', 'method');
            $shifts->close(['counted' => $drawer() + $off, 'noncash' => $noncash, 'note' => $off ? 'Sudah dihitung dua kali' : ''], $cashier);
            if ($drawer() > 500000) {
                $cash->transfer(['from' => 'Kas', 'amount' => $drawer() - 500000, 'date' => $date, 'note' => 'Setor hasil penjualan']);
            }
            if ($d % 2 === 0) {
                $low = array_filter($stock->ingredients(), fn ($i) => $i['qty'] < $i['min_qty'] * 2);
                foreach (self::SUPPLIERS as $from => $names) {
                    if ($rows = array_values(array_filter($low, fn ($i) => in_array($i['name'], $names, true)))) {
                        $id = $order($from, $rows);
                        $purchases->receive($id, ['account' => 'Bank', 'items' => $purchases->show($id)['items']]);
                    }
                }
                foreach ($low as $i) {
                    if (! in_array($i['name'], array_merge(...array_values(self::SUPPLIERS)), true)) {
                        $stock->in($i['id'], ['qty' => $i['min_qty'] * 3, 'total' => (int) round($i['min_qty'] * 3 * $i['cost']), 'account' => 'Bank']);
                    }
                }
            }
            if ($d % 7 === 6) {
                $out('Gaji karyawan', 1400000, $date, 'Gaji mingguan');
            }
            if ($d === 10) {
                $out('Listrik & air', 850000, $date);
            }
            if ($d === 12) {
                $stock->waste($ing['Susu segar'], ['qty' => 500, 'note' => 'Basi']);
            }
        }
        if (! $shifts->status($kasir)['current']) {
            Carbon::setTestNow($now->copy()->subMinutes(80));
            $shifts->open(['opening' => $drawer()], $kasir);
        }

        $this->option('utama') || $this->team($now, [$kasir, $sari], $admin);

        // Dua PO yang masih ditunggu
        $all = $stock->ingredients();
        foreach (['Contoh Roastery' => ['Biji kopi espresso', 'Bubuk matcha'], 'Contoh Kemasan' => ['Gelas & tutup']] as $from => $names) {
            $order($from, array_values(array_filter($all, fn ($i) => in_array($i['name'], $names, true))));
        }

        // Pesanan yang baru masuk, supaya halaman Barista tidak kosong
        $byName = array_column($menu, null, 'name');
        $new = function (int $minutes, string $type, string $customer, array $items) use ($now, $orders, $kasir, $byName, $choose) {
            Carbon::setTestNow($now->copy()->subMinutes($minutes));

            return $orders->checkout(['type' => $type, 'customer' => $customer, 'method' => 'QRIS', 'items' => array_map(fn ($name, $qty) => ['menu_id' => $byName[$name]['id'], 'qty' => $qty, 'options' => $choose($byName[$name])], array_keys($items), $items)], $kasir);
        };
        $done($new(28, 'dine', 'Dewi', ['Nasi Ayam Sambal' => 2, 'Teh Lemon' => 2]));
        $new(18, 'dine', 'Bagas', ['Matcha Latte' => 1, 'Roti Bakar Kaya' => 1]);
        $new(9, 'takeaway', 'Rina', ['Es Kopi Susu Aren' => 2, 'Croissant Mentega' => 1]);
        $new(4, 'dine', '', ['Americano' => 2, 'Kentang Goreng' => 1]);
    }
}
