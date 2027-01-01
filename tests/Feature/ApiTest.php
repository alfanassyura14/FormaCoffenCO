<?php

namespace Tests\Feature;

use App\Services\UserService;
use App\Support\Excel;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ApiTest extends TestCase
{
    /** Tiap panggilan memakai cookie sesi sendiri, seperti browser yang berbeda. */
    private function send(?string $session, string $method, string $path, array $body = [], ?string $raw = null): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $this->app['session']->forgetDrivers();
        $this->app->forgetInstance('session.store');
        $cookies = $session ? $this->withCookie(config('session.cookie'), $session)->prepareCookiesForRequest() : [];
        $server = $this->transformHeadersToServerVars(['Accept' => 'application/json', 'Content-Type' => $raw === null ? 'application/json' : 'image/png']);

        return $this->call($method, '/api'.$path, [], $cookies, [], $server, $raw ?? json_encode($body));
    }

    private function sessionOf(TestResponse $r): string
    {
        return $r->assertOk()->getCookie(config('session.cookie'))->getValue();
    }

    private function admin(array $user): string
    {
        app(UserService::class)->save(null, [...$user, 'role' => 'admin']);

        return $this->sessionOf($this->send(null, 'POST', '/auth/login', $user));
    }

    public function test_login_hak_akses_dan_foto_menu(): void
    {
        foreach (['/boot', '/queue', '/cash?from=2026-01-01&to=2026-01-02', '/users', '/menu/1/photo'] as $p) {
            $this->send(null, 'GET', $p)->assertStatus(401);
        }
        $this->send(null, 'GET', '/auth')->assertJson(['user' => null, 'demo' => null]);

        $boss = ['username' => 'Bos', 'name' => 'Pemilik', 'password' => 'rahasia-uji'];
        // Tidak ada pendaftaran: akun pertama hanya dari server.
        $this->send(null, 'POST', '/auth/setup', $boss)->assertStatus(404);
        $this->assertStringContainsString('pos:buat-admin', $this->send(null, 'POST', '/auth/login', $boss)->assertStatus(401)->json('error'));
        $this->artisan('pos:buat-admin')->expectsQuestion('Nama', 'Pemilik')->expectsQuestion('Username', 'Bos')->expectsQuestion('Password (minimal 8 karakter)', 'rahasia-uji')->expectsQuestion('Ulangi password', 'rahasia-uji')->assertSuccessful();
        $r = $this->send(null, 'POST', '/auth/login', $boss);
        $a = $this->sessionOf($r);
        $cookie = $r->getCookie(config('session.cookie'));
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('strict', $cookie->getSameSite());
        $dina = $this->send($a, 'POST', '/users', ['username' => 'dina', 'name' => 'Dina', 'role' => 'kasir', 'menus' => ['kasir', 'barista', 'refund', 'absen', 'jadwal', 'cuti'], 'password' => 'kasir-uji-1'])->assertOk()->json('id');
        $this->assertStringNotContainsString('password', $this->send($a, 'GET', '/users')->getContent());

        $k = $this->sessionOf($this->send(null, 'POST', '/auth/login', ['username' => 'dina', 'password' => 'kasir-uji-1']));
        $menu = $this->send($k, 'GET', '/boot')->assertOk()->json('menu.0');
        $this->assertArrayNotHasKey('hpp', $menu);
        $this->assertArrayNotHasKey('recipe', $menu);
        $this->assertArrayHasKey('hpp', $this->send($a, 'GET', '/boot')->json('menu.0'));

        $order = ['type' => 'takeaway', 'method' => 'QRIS', 'items' => [['menu_id' => 1, 'qty' => 1]]];
        $this->send($k, 'POST', '/orders', $order)->assertStatus(409);
        $opened = $this->send($k, 'POST', '/shift/open', ['opening' => 100000])->assertOk()->json('current');
        $this->assertTrue($opened['mine']);
        $this->assertArrayNotHasKey('expected', $opened);
        $this->send($a, 'POST', '/orders', $order)->assertStatus(409);
        $sale = $this->send($k, 'POST', '/orders', $order)->assertOk()->assertJson(['cashier' => 'Dina'])->json('id');
        // Total transaksi untuk tutup shift: pemilik shift dan admin.
        foreach ([$k, $a] as $who) {
            $now = $this->send($who, 'GET', '/shift')->assertOk()->json();
            $this->assertSame([1, $now['opening'] + collect($now['drawer'])->sum(fn ($r) => $r['kind'] === 'in' ? $r['amount'] : -$r['amount'])], [array_sum(array_column($now['methods'], 'n')), $now['expected']]);
        }
        foreach ([['GET', '/dashboard'], ['GET', '/suppliers'], ['GET', '/purchases'], ['POST', '/purchases'], ['GET', '/users'], ['GET', '/sales?from=2026-01-01&to=2026-01-02'], ['POST', '/refunds/1/approve'], ['POST', '/refunds/1/reject'], ['GET', '/waiting'], ['GET', '/attendance?from=2026-01-01&to=2026-01-02'], ['GET', '/attendance/1/in'], ['GET', '/faces'], ['POST', '/faces/1'], ['PUT', '/schedules'], ['PUT', '/schedules/shifts'], ['POST', '/schedules/copy'], ['POST', '/leaves/1/approve'], ['POST', '/leaves/1/reject'], ['PATCH', '/menu/1'], ['PUT', '/settings'], ['GET', '/shifts?from=2026-01-01&to=2026-01-02'], ['POST', '/groups'], ['DELETE', '/groups/1']] as [$m, $p]) {
            $this->send($k, $m, $p, ['x' => 1])->assertStatus(403);
        }

        $this->send($a, 'PUT', '/menu/1/photo', raw: '<svg onload=x>')->assertStatus(400);
        $this->send($a, 'PUT', '/menu/1/photo', raw: str_repeat('x', 3 * 1024 * 1024 + 1))->assertStatus(413);
        $png = "\x89PNG\r\n\x1a\n".random_bytes(100_000);
        $this->send($a, 'PUT', '/menu/1/photo', raw: $png)->assertOk();
        $photo = $this->send($k, 'GET', '/menu/1/photo')->assertHeader('Content-Type', 'image/png');
        $this->assertSame($png, $photo->getContent());

        $bos = collect($this->send($a, 'GET', '/users')->json())->firstWhere('username', 'bos')['id'];
        $this->send($a, 'PUT', "/users/$bos", ['username' => 'bos', 'name' => 'x', 'role' => 'kasir'])->assertStatus(400);
        $wifi = ['wifi_name' => 'Forma', 'wifi_password' => 'Kopi 1972'];
        $this->send($a, 'PUT', '/settings', ['name' => 'Forma', 'tax_rate' => 10, ...$wifi])->assertOk();
        $this->send($k, 'GET', '/boot')->assertJson(['settings' => $wifi]);
        $this->send($a, 'GET', '/tidak-ada')->assertStatus(404)->assertJson(['error' => 'Address not found']);

        $k2 = $this->sessionOf($this->send(null, 'POST', '/auth/login', ['username' => 'dina', 'password' => 'kasir-uji-1']));
        $this->send($k, 'POST', '/auth/logout')->assertOk();
        $this->send($k, 'GET', '/boot')->assertStatus(401);
        // Menonaktifkan akun langsung mengeluarkan semua perangkatnya.
        $this->send($k2, 'GET', '/boot')->assertOk();
        $this->send($a, 'PUT', "/users/$dina", ['username' => 'dina', 'name' => 'Dina', 'role' => 'kasir', 'active' => false])->assertOk();
        $this->send($k2, 'GET', '/boot')->assertStatus(401);

        for ($i = 0; $i < 5; $i++) {
            $this->send(null, 'POST', '/auth/login', ['username' => 'bos', 'password' => 'salah'])->assertStatus(401);
        }
        $this->send(null, 'POST', '/auth/login', ['username' => 'bos', 'password' => 'rahasia-uji'])->assertStatus(429);
    }

    public function test_akses_menu_per_akun(): void
    {
        $a = $this->admin(['username' => 'bos', 'name' => 'Bos', 'password' => 'rahasia-uji']);
        $sari = ['username' => 'sari', 'name' => 'Sari', 'role' => 'kasir', 'password' => 'kasir-uji-1'];
        $this->send($a, 'POST', '/users', [...$sari, 'menus' => []])->assertStatus(400);
        $this->send($a, 'POST', '/users', [...$sari, 'menus' => ['pengguna']])->assertStatus(400);
        $id = $this->send($a, 'POST', '/users', $sari)->assertOk()->json('id');
        $k = $this->sessionOf($r = $this->send(null, 'POST', '/auth/login', $sari));
        $default = ['kasir', 'barista', 'dashboard', 'refund', 'absen', 'jadwal', 'cuti', 'stok', 'po'];
        $this->assertSame($default, $r->json('user.menus'));
        // Semua peran selain admin mulai dengan akses yang sama, dan tidak satu pun bisa mengelola akun atau menyetujui.
        foreach (['barista', 'headbar', 'kitchen', 'purchasing'] as $role) {
            $u = ['username' => "uji.$role", 'name' => $role, 'role' => $role, 'password' => 'kasir-uji-1'];
            $this->send($a, 'POST', '/users', $u)->assertOk();
            $s = $this->sessionOf($r = $this->send(null, 'POST', '/auth/login', $u)->assertOk());
            $this->assertSame([$role, $default], [$r->json('user.role'), $r->json('user.menus')]);
            foreach ([['GET', '/users'], ['GET', '/waiting'], ['POST', '/leaves/1/approve'], ['GET', '/cash?from=2026-01-01&to=2026-01-02']] as [$m, $p]) {
                $this->send($s, $m, $p)->assertStatus(403);
            }
            $this->send($s, 'GET', '/purchases')->assertOk();
        }
        $this->send($a, 'POST', '/users', [...$sari, 'username' => 'lain', 'role' => 'manajer'])->assertStatus(400);

        // menu => alamat yang dibukanya; tiap menu hanya membuka miliknya sendiri.
        $open = [
            'barista' => ['/queue'], 'refund' => ['/refunds', '/refunds/orders?q=abc'], 'dashboard' => ['/dashboard'], 'laporan' => ['/cash?from=2026-01-01&to=2026-01-02', '/sales?from=2026-01-01&to=2026-01-02', '/shifts?from=2026-01-01&to=2026-01-02'],
            'stok' => ['/ingredients', '/moves'], 'po' => ['/purchases', '/ingredients', '/suppliers'], 'menu' => ['/ingredients'], 'supplier' => ['/suppliers'], 'absen' => ['/attendance/me'], 'jadwal' => ['/schedules?date=2026-01-01'], 'cuti' => ['/leaves'],
        ];
        $paths = array_unique(array_merge(...array_values($open)));
        foreach ($open as $menu => $allowed) {
            $this->send($a, 'PUT', "/users/$id", [...$sari, 'password' => '', 'menus' => [$menu]])->assertOk();
            foreach ($paths as $p) {
                $this->assertSame(in_array($p, $allowed, true) ? 200 : 403, $this->send($k, 'GET', $p)->getStatusCode(), "$menu $p");
            }
            $this->send($k, 'GET', '/users')->assertStatus(403);
            $this->send($k, 'PUT', "/users/$id", [...$sari, 'role' => 'admin'])->assertStatus(403);
            $this->send($k, 'POST', '/shift/open', ['opening' => 0])->assertStatus(403);
            $this->send($k, 'PUT', '/settings', ['name' => 'x', 'tax_rate' => 1])->assertStatus(403);
            $boot = $this->send($k, 'GET', '/boot')->assertOk();
            $this->assertSame([$menu], $boot->json('user.menus'));
            $this->assertSame($menu === 'menu', array_key_exists('hpp', $boot->json('menu.0')));
            $this->assertSame($menu === 'laporan', $boot->json('cashCategories') !== null);
        }
        // Mengubah data lain tanpa mengirim menus tidak mereset aksesnya.
        $this->send($a, 'PUT', "/users/$id", [...$sari, 'name' => 'Sari W', 'password' => ''])->assertOk();
        $this->assertSame(['cuti'], collect($this->send($a, 'GET', '/users')->json())->firstWhere('id', $id)['menus']);
        $this->send($a, 'PUT', "/users/$id", [...$sari, 'password' => '', 'role' => 'admin'])->assertOk();
        $this->send($k, 'GET', '/users')->assertOk();
    }

    public function test_menghapus_pengguna(): void
    {
        $a = $this->admin(['username' => 'bos', 'name' => 'Bos', 'password' => 'rahasia-uji']);
        $dina = ['username' => 'dina', 'name' => 'Dina', 'role' => 'kasir', 'password' => 'kasir-uji-1'];
        $id = $this->send($a, 'POST', '/users', $dina)->assertOk()->json('id');
        $k = $this->sessionOf($this->send(null, 'POST', '/auth/login', $dina));
        $bos = collect($this->send($a, 'GET', '/users')->json())->firstWhere('username', 'bos')['id'];
        $this->send($k, 'DELETE', "/users/$bos")->assertStatus(403);
        $this->send($a, 'DELETE', "/users/$bos")->assertStatus(409);

        $this->send($k, 'POST', '/shift/open', ['opening' => 0])->assertOk();
        $this->send($a, 'DELETE', "/users/$id")->assertStatus(409);
        $this->send($k, 'POST', '/shift/close', ['counted' => 0])->assertOk();
        $this->send($a, 'DELETE', "/users/$id")->assertOk();

        $this->send($k, 'GET', '/boot')->assertStatus(401);
        $this->send(null, 'POST', '/auth/login', $dina)->assertStatus(401);
        $this->assertSame(['bos'], array_column($this->send($a, 'GET', '/users')->json(), 'username'));
        $this->send($a, 'PUT', "/users/$id", $dina)->assertStatus(404);
        $this->send($a, 'DELETE', "/users/$id")->assertStatus(404);
        // Riwayat shift tetap ada, dan username bisa dipakai lagi.
        $today = now()->format('Y-m-d');
        $this->assertSame('Dina', $this->send($a, 'GET', "/shifts?from=$today&to=$today")->json('0.cashier'));
        $this->assertNotSame($id, $this->send($a, 'POST', '/users', $dina)->assertOk()->json('id'));
    }

    public function test_refund_hanya_disetujui_admin(): void
    {
        $a = $this->admin(['username' => 'bos', 'name' => 'Bos', 'password' => 'rahasia-uji']);
        [$d, $s] = array_map(function ($n) use ($a) {
            $u = ['username' => $n, 'name' => ucfirst($n), 'role' => 'kasir', 'password' => 'kasir-uji-1', 'menus' => ['kasir', 'laporan', 'refund']];
            $this->send($a, 'POST', '/users', $u)->assertOk();

            return $this->sessionOf($this->send(null, 'POST', '/auth/login', $u));
        }, ['dina', 'sari']);
        $this->send($d, 'POST', '/shift/open', ['opening' => 0])->assertOk();
        $sell = fn () => $this->send($d, 'POST', '/orders', ['type' => 'takeaway', 'method' => 'QRIS', 'customer' => 'Tamu', 'items' => [['menu_id' => 1, 'qty' => 1]]])->assertOk()->json();
        [$x, $y] = [$sell(), $sell()];
        // Jalan lama tanpa persetujuan sudah tidak ada.
        $this->send($d, 'POST', "/orders/{$x['id']}/void", ['reason' => 'x'])->assertStatus(404);
        $this->assertSame([], $this->send($d, 'GET', '/refunds/orders?q=ta')->json());
        $this->assertCount(2, $this->send($d, 'GET', '/refunds/orders?q=tam')->json());
        $this->send($d, 'POST', '/refunds', ['order_id' => $x['id'], 'reason' => ' ', 'restock' => true])->assertStatus(400);
        $this->send($d, 'POST', '/refunds', ['order_id' => $x['id'], 'reason' => 'salah'])->assertStatus(400);
        $r = $this->send($d, 'POST', '/refunds', ['order_id' => $x['id'], 'reason' => 'salah', 'restock' => true])->assertOk()->assertJson(['status' => 'menunggu', 'order' => ['status' => 'paid', 'refund' => 'menunggu']])->json('id');
        $this->send($d, 'POST', '/refunds', ['order_id' => $x['id'], 'reason' => 'lagi', 'restock' => true])->assertStatus(409);
        $this->assertCount(1, $this->send($d, 'GET', '/refunds/orders?q=tam')->json());
        foreach (['approve', 'reject'] as $act) {
            $this->send($d, 'POST', "/refunds/$r/$act", ['note' => 'x'])->assertStatus(403);
        }
        $this->send($s, 'GET', "/refunds/$r")->assertStatus(404);
        $this->assertSame([], $this->send($s, 'GET', '/refunds')->json());
        $this->assertSame(['refund' => 1, 'cuti' => 0], $this->send($a, 'GET', '/boot')->json('waiting'));
        $this->assertNull($this->send($d, 'GET', '/boot')->json('waiting'));

        $this->send($a, 'POST', "/refunds/$r/reject", ['note' => ''])->assertStatus(400);
        $this->send($a, 'POST', "/refunds/$r/reject", ['note' => 'sudah diganti'])->assertOk()->assertJson(['status' => 'ditolak', 'decided_by' => 'Bos', 'order' => ['status' => 'paid']]);
        $this->send($a, 'POST', "/refunds/$r/approve")->assertStatus(409);
        // Setelah ditolak boleh diajukan lagi.
        $r = $this->send($d, 'POST', '/refunds', ['order_id' => $x['id'], 'reason' => 'salah', 'restock' => true])->assertOk()->json('id');
        $this->send($a, 'POST', "/refunds/$r/approve")->assertOk()->assertJson(['status' => 'disetujui', 'order' => ['status' => 'void', 'refund' => 'disetujui']]);
        $this->send($a, 'POST', "/refunds/$r/approve")->assertStatus(409);
        $this->send($d, 'POST', '/refunds', ['order_id' => $x['id'], 'reason' => 'lagi', 'restock' => true])->assertStatus(409);
        // Admin yang mengajukan langsung selesai.
        $this->send($a, 'POST', '/refunds', ['order_id' => $y['id'], 'reason' => 'komplain', 'restock' => false])->assertOk()->assertJson(['status' => 'disetujui', 'decided_by' => 'Bos']);
        $this->send($a, 'GET', '/waiting')->assertJson(['refund' => 0]);

        // Daftar mengikuti tanggal pengajuan; yang menunggu selalu ikut, dan karyawan hanya melihat miliknya.
        $z = $sell();
        $this->send($d, 'POST', '/refunds', ['order_id' => $z['id'], 'reason' => 'tumpah', 'restock' => false])->assertOk();
        $today = now()->format('Y-m-d');
        $count = fn ($who, string $q = '') => count($this->send($who, 'GET', "/refunds$q")->assertOk()->json());
        $this->assertSame([4, 3, 4, 1, 1, 0], [$count($a), $count($d), $count($a, "?from=$today&to=$today"), $count($a, '?from=2020-01-01&to=2020-01-02'), $count($d, '?from=2020-01-01&to=2020-01-02'), $count($s)]);
        $this->send($a, 'GET', '/refunds?from=x&to=2020-01-02')->assertStatus(400);
    }

    public function test_import_bahan_dan_menu(): void
    {
        $a = $this->admin(['username' => 'bos', 'name' => 'Bos', 'password' => 'rahasia-uji']);
        $post = fn (string $path, string $csv) => $this->send($a, 'POST', $path, raw: $csv);
        $n = fn () => [DB::table('ingredients')->where('deleted', 0)->count(), DB::table('menu_items')->where('deleted', 0)->count(), DB::table('categories')->count()];
        [$i, $m, $c] = $n();

        // Titik koma, koma desimal, dan huruf Windows-1252 dari Excel; kolom boleh bertukar urutan.
        $csv = mb_convert_encoding("Unit;Ingredient name;Minimum stock;Opening stock;Cost per unit\r\ng;Uji Crème;0,5;2000;12,5\r\n;;;;\r\nml;CONTOH Susu;1;1;1\r\npcs;Uji Gelas;;;\r\n", 'Windows-1252', 'UTF-8');
        $post('/ingredients/import', $csv)->assertOk()->assertJson(['added' => 2, 'skipped' => 1, 'errors' => 0, 'saved' => false, 'rows' => [['line' => 2, 'status' => 'new'], ['line' => 4, 'message' => 'Example row']]]);
        $this->assertSame([$i, $m, $c], $n());
        $post('/ingredients/import?save=1', $csv)->assertOk()->assertJson(['added' => 2, 'saved' => true]);
        $x = (array) DB::table('ingredients')->where('name', 'Uji Crème')->first();
        $this->assertEquals([2000, 0.5, 12.5, 25000], [$x['qty'], $x['min_qty'], $x['cost'], $x['value']]);
        $post('/ingredients/import?save=1', $csv)->assertOk()->assertJson(['added' => 0, 'skipped' => 3]);
        $this->assertSame([$i + 2, $m, $c], $n());

        $head = "\u{FEFF}Item name,Category,Selling price,Made at,Ingredient,Amount,Variants\n";
        $ok = "Uji Latte,Kategori Uji,Rp 18.000,bar,uji  crème,18,\n,,,,Uji Gelas,1,\n\"Uji Roti, besar\",kategori uji,15000,Kitchen,,,\n";
        $post('/menu/import', $head.$ok)->assertOk()->assertJson(['added' => 2, 'rows' => [['line' => 2, 'value' => ['price' => 18000, 'new_category' => true, 'recipe' => [['qty' => 18], ['name' => 'Uji Gelas', 'unit' => 'pcs']]]], ['line' => 4, 'name' => 'Uji Roti, besar']]]);
        $bad = ['Uji A,,1000,Bar,,,' => 'Category', 'Uji A,K,,Bar,,,' => 'price is required', 'Uji A,K,18,Bar,,,' => 'too low', 'Uji A,K,x,Bar,,,' => 'price is not valid', 'Uji A,K,1000,Atap,,,' => 'Made at',
            'Uji A,K,1000,Bar,Tidak Ada,1,' => 'not in the list', 'Uji A,K,1000,Bar,Uji Gelas,,' => 'Amount of Uji Gelas is required', 'Uji A,K,1000,Bar,,5,' => 'no ingredient', 'Uji A,K,1000,Bar,Uji Gelas,1.500,' => 'unclear',
            'Uji A,K,1000,Bar,Uji Gelas,0,' => 'not valid', "Uji A,K,1000,Bar,Uji Gelas,1,\n,,,,uji gelas,2," => 'Row 6: Uji Gelas is used twice', 'Uji A,K,1000,Bar,,,Tidak Ada' => 'Variant', 'uji latte,K,1000,Bar,,,' => 'Same name as row 2', ',K,1000,Bar,,,' => 'name is required'];
        foreach ($bad as $row => $why) {
            $r = $post('/menu/import', $head.$ok.$row)->assertOk()->assertJson(['added' => 2, 'errors' => 1]);
            $this->assertStringContainsString($why, $r->json('rows.2.message'));
        }
        // Satu baris salah: tidak ada yang tersimpan.
        $post('/menu/import?save=1', $head.$ok.'Uji A,K,x,Bar,,,')->assertStatus(409);
        $this->assertSame([$i + 2, $m, $c], $n());
        $post('/menu/import?save=1', $head.$ok)->assertOk();
        $this->assertSame([$i + 2, $m + 2, $c + 1], $n());
        $latte = collect($this->send($a, 'GET', '/boot')->json('menu'))->firstWhere('name', 'Uji Latte');
        $this->assertSame([18000, 'bar', 2, 1], [$latte['price'], $latte['station'], count($latte['recipe']), $latte['active']]);
        // Nama yang diulang di tiap baris juga dianggap satu menu; baris lanjutan CONTOH ikut dilewati.
        $post('/menu/import', $head."CONTOH A,K,1000,Bar,Tidak Ada,1,\n,,,,Juga Tidak,1,\nUji B,K,1000,Bar,Uji Gelas,1,\nUji B,K,1000,Bar,uji crème,2,\n")->assertJson(['added' => 1, 'skipped' => 1, 'errors' => 0]);
        // Template dari aplikasi bisa langsung diunggah, dan pecahan dari Excel tidak disangka ribuan.
        foreach (['/menu', '/ingredients'] as $p) {
            $x = $this->send($a, 'GET', "$p/template")->assertOk()->getContent();
            $post("$p/import", $x)->assertOk()->assertJson(['added' => 0, 'skipped' => 2, 'errors' => 0]);
        }
        $x = Excel::template(['Ingredient name' => ['width' => 9], 'Unit' => ['width' => 9], 'Minimum stock' => ['width' => 9], 'Opening stock' => ['width' => 9], 'Cost per unit' => ['width' => 9]], [['Uji <&> "x"', 'g', 1.234, 1500, 0.1]], ['Unit' => ['g']], 9);
        $post('/ingredients/import', $x)->assertJson(['added' => 1, 'rows' => [['line' => 2, 'name' => 'Uji <&> "x"', 'value' => ['min_qty' => 1.234, 'qty' => 1500, 'cost' => 0.1]]]]);
        $post('/ingredients/import', substr($x, 0, -300))->assertStatus(400);
        $post('/ingredients/import', substr_replace($x, str_repeat("\xFF", 200), 400, 200))->assertStatus(400);

        foreach (['' => 'no rows', $head => 'no rows', "Nama,Harga\na,1" => 'does not match', "PK\x03\x04abc" => 'could not be read', "\xD0\xCF\x11\xE0abc" => 'too old', $head.str_repeat("Uji,K,1000,Bar,,,\n", 1001) => 'at most 1000'] as $file => $why) {
            $this->assertStringContainsString($why, $post('/menu/import', $file)->assertStatus(400)->json('error'));
        }
        $u = ['username' => 'dina', 'name' => 'Dina', 'password' => 'kasir-uji-1', 'role' => 'kasir', 'menus' => ['kasir']];
        $this->send($a, 'POST', '/users', $u)->assertOk();
        $k = $this->sessionOf($this->send(null, 'POST', '/auth/login', $u));
        foreach (['/menu/import', '/ingredients/import'] as $p) {
            $this->send($k, 'POST', $p, raw: $head)->assertStatus(403);
            $this->send($k, 'GET', str_replace('import', 'template', $p))->assertStatus(403);
        }
    }

    public function test_import_akun(): void
    {
        $a = $this->admin(['username' => 'bos', 'name' => 'Bos', 'password' => 'rahasia-uji']);
        $post = fn (string $csv, string $q = '', ?string $who = null) => $this->send($who ?? $a, 'POST', "/users/import$q", raw: $csv);
        $head = "Name,Username,Password,Role\n";
        $ok = "Dina Putri,Dina,kopi-susu-12,Cashier\nDina Putri,dina.2,01234567,admin\nEko,eko,kopi-susu-12,Head Bar\n";
        $r = $post($head.$ok)->assertOk()->assertJson(['added' => 3, 'errors' => 0, 'rows' => [['value' => ['username' => 'dina', 'role' => 'kasir']], ['value' => ['role' => 'admin']], ['value' => ['role' => 'headbar']]]]);
        $this->assertStringNotContainsString('kopi-susu', $r->getContent());
        foreach ([',x-1,kopi-susu-12,Admin' => 'Name is required', 'A,ab,kopi-susu-12,Admin' => 'at least 3', 'A,a b c,kopi-susu-12,Admin' => 'username', 'A,abc,pendek,Admin' => 'at least 8', 'A,abc,kopi-susu-12,Bos' => 'Role', 'A,DINA,kopi-susu-12,Admin' => 'Same username as row 2', 'A,,kopi-susu-12,Admin' => 'Username is required'] as $row => $why) {
            $this->assertStringContainsString($why, $post($head.$ok.$row)->assertJson(['added' => 3, 'errors' => 1])->json('rows.3.message'));
            $post($head.$ok.$row, '?save=1')->assertStatus(409);
        }
        $this->assertSame(1, DB::table('users')->count());
        $this->assertStringNotContainsString('kopi-susu', $post($head.$ok, '?save=1')->assertOk()->assertJson(['added' => 3, 'saved' => true])->getContent());
        // Password-nya teracak dan bisa dipakai masuk, termasuk yang diawali angka nol.
        $this->assertStringStartsWith('$2y$', DB::table('users')->where('username', 'dina')->value('password'));
        $k = $this->sessionOf($this->send(null, 'POST', '/auth/login', ['username' => 'dina', 'password' => 'kopi-susu-12'])->assertOk());
        $this->send(null, 'POST', '/auth/login', ['username' => 'dina.2', 'password' => '01234567'])->assertOk();
        $this->assertContains('kasir', $this->send($k, 'GET', '/boot')->json('user.menus'));
        // Username yang sudah ada dilewati, jadi password lama tidak tertimpa.
        $post($head."Lain,bos,kopi-susu-99,Cashier\n", '?save=1')->assertJson(['added' => 0, 'skipped' => 1]);
        $this->send(null, 'POST', '/auth/login', ['username' => 'bos', 'password' => 'rahasia-uji'])->assertOk()->assertJsonPath('user.role', 'admin');
        $post($this->send($a, 'GET', '/users/template')->assertOk()->getContent())->assertJson(['added' => 0, 'skipped' => 2, 'errors' => 0]);
        $post($head.str_repeat("A,abc,kopi-susu-12,Admin\n", 101))->assertStatus(400);
        $post($head.$ok, '', $k)->assertStatus(403);
        $this->send($k, 'GET', '/users/template')->assertStatus(403);
    }

    public function test_akun_keluar_sendiri_setelah_24_jam(): void
    {
        $this->freezeTime();
        $user = ['username' => 'bos', 'name' => 'Bos', 'password' => 'rahasia-uji'];
        $a = $this->admin($user);
        $this->assertSame(86400, $this->send($a, 'GET', '/boot')->json('session_left'));
        // Tetap dihitung dari saat masuk, walau terus dipakai atau password diganti.
        $this->travel(13)->hours();
        $this->send($a, 'POST', '/auth/password', ['old' => 'rahasia-uji', 'password' => 'password-baru'])->assertOk();
        $this->travel(10)->hours();
        $this->assertSame(3600, $this->send($a, 'GET', '/boot')->assertOk()->json('session_left'));
        $this->travel(3599)->seconds();
        $this->send($a, 'GET', '/boot')->assertOk();
        $this->travel(1)->seconds();
        $this->send($a, 'GET', '/boot')->assertStatus(401);
        $this->send($a, 'GET', '/auth')->assertJson(['user' => null]);
        $b = $this->sessionOf($this->send(null, 'POST', '/auth/login', ['username' => 'bos', 'password' => 'password-baru']));
        $this->assertSame(86400, $this->send($b, 'GET', '/boot')->assertOk()->json('session_left'));
    }

    public function test_ganti_password_mengeluarkan_perangkat_lain(): void
    {
        $user = ['username' => 'bos', 'name' => 'Bos', 'password' => ' spasi depan '];
        $a = $this->admin($user);
        $b = $this->sessionOf($this->send(null, 'POST', '/auth/login', $user));
        $this->send($a, 'POST', '/auth/password', ['old' => 'spasi depan', 'password' => 'password-baru'])->assertStatus(400);
        $this->send($a, 'POST', '/auth/password', ['old' => ' spasi depan ', 'password' => 'password-baru'])->assertOk();
        $this->send($a, 'GET', '/boot')->assertOk();
        $this->send($b, 'GET', '/boot')->assertStatus(401);
    }
}
