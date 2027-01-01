<?php

namespace Tests\Feature;

use App\Services\UserService;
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
        $dina = $this->send($a, 'POST', '/users', ['username' => 'dina', 'name' => 'Dina', 'role' => 'kasir', 'password' => 'kasir-uji-1'])->assertOk()->json('id');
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
        $this->assertSame(['kasir', 'barista', 'refund', 'absen', 'jadwal', 'cuti'], $r->json('user.menus'));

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
