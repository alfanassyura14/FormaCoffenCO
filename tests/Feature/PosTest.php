<?php

namespace Tests\Feature;

use App\Exceptions\UserError;
use App\Models\User;
use App\Services\CashService;
use App\Services\MenuService;
use App\Services\OptionService;
use App\Services\OrderService;
use App\Services\PurchaseService;
use App\Services\RefundService;
use App\Services\ReportService;
use App\Services\ShiftService;
use App\Services\StockService;
use App\Services\SupplierService;
use Closure;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PosTest extends TestCase
{
    private User $dina;

    private User $raka;

    private User $bos;

    private OrderService $orders;

    private StockService $stock;

    private CashService $cash;

    private ShiftService $shifts;

    private OptionService $options;

    private ReportService $reports;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('stock_moves')->update(['at' => '2026-01-01T07:00:00']);
        $this->setDay(5);
        foreach (['dina' => 'kasir', 'raka' => 'kasir', 'bos' => 'admin'] as $name => $role) {
            $this->$name = User::create(['username' => $name, 'name' => ucfirst($name), 'role' => $role, 'password' => 'x', 'active' => true]);
        }
        foreach (['orders' => OrderService::class, 'stock' => StockService::class, 'cash' => CashService::class, 'shifts' => ShiftService::class, 'options' => OptionService::class, 'reports' => ReportService::class] as $k => $class) {
            $this->$k = app($class);
        }
        $this->shifts->open(['opening' => 0], $this->dina);
    }

    private function setDay(int $d): void
    {
        $this->travelTo(sprintf('2026-01-%02d 10:00:00', $d));
    }

    private function id(string $name): int
    {
        return array_column(app(MenuService::class)->list(), 'id', 'name')[$name];
    }

    private function ing(string $name): array
    {
        return array_column($this->stock->ingredients(), null, 'name')[$name];
    }

    /** @param  array<string, int>  $items  nama menu => jumlah */
    private function buy(array $items, array $more = []): array
    {
        return $this->orders->checkout(['type' => 'takeaway', 'method' => 'QRIS', 'items' => array_map(fn ($n, $qty) => ['menu_id' => $this->id($n), 'qty' => $qty], array_keys($items), $items), ...$more], $this->dina);
    }

    private function refuses(string $pattern, Closure $fn): void
    {
        try {
            $fn();
        } catch (UserError $e) {
            $this->assertMatchesRegularExpression($pattern, $e->getMessage());

            return;
        }
        $this->fail("Seharusnya ditolak: $pattern");
    }

    private function balanced(string $to): void
    {
        $b = $this->reports->report('2026-01-01', $to)['balance'];
        $this->assertSame($b['totalAssets'], $b['totalClaims'], "neraca seimbang per $to");
    }

    public function test_purchase_order(): void
    {
        $suppliers = app(SupplierService::class);
        $po = app(PurchaseService::class);
        $s = $suppliers->save(null, ['name' => 'Toko Susu'])['id'];
        $this->refuses('/already exists/', fn () => $suppliers->save(null, ['name' => 'toko susu']));
        $this->refuses('/only contain digits/', fn () => $suppliers->save($s, ['name' => 'Toko Susu', 'phone' => 'telepon']));
        $suppliers->save($s, ['name' => 'Toko Susu', 'phone' => '+62 812-0000-111']);
        $this->assertSame('+62 812-0000-111', $suppliers->list()[0]['phone']);
        $milk = $this->ing('Susu segar');
        $tea = $this->ing('Teh hitam');
        $line = fn (array $i, $qty, $total) => ['ingredient_id' => $i['id'], 'qty' => $qty, 'total' => $total];
        $this->refuses('/at least one/', fn () => $po->save(null, ['supplier_id' => $s, 'items' => []], 'Bos'));
        $this->refuses('/listed twice/', fn () => $po->save(null, ['supplier_id' => $s, 'items' => [$line($milk, 1, 1), $line($milk, 2, 2)]], 'Bos'));
        $id = $po->save(null, ['supplier_id' => $s, 'items' => [$line($milk, 1000, 20000)]], 'Bos')['id'];
        $po->save($id, ['supplier_id' => $s, 'items' => [$line($milk, 5000, 100000), $line($tea, 100, 15000)]], 'Bos');
        $p = $po->show($id);
        $this->assertSame(['PO-260105-001', 'dipesan', 115000, 'Toko Susu'], [$p['code'], $p['status'], $p['total'], $p['supplier']]);
        // Belum diterima: stok dan kas tetap.
        $this->assertSame([$milk, 0], [$this->ing('Susu segar'), $this->cash->balances()[1]['balance']]);
        $this->refuses('/not been received/', fn () => $suppliers->delete($s));
        $extra = $this->stock->save(null, ['name' => 'Oat', 'unit' => 'ml', 'min_qty' => 0])['id'];
        $other = $po->save(null, ['supplier_id' => $s, 'items' => [['ingredient_id' => $extra, 'qty' => 1, 'total' => 1]]], 'Bos')['id'];
        $this->refuses('/purchase order/', fn () => $this->stock->delete($extra));
        $po->cancel($other);
        $this->refuses('/has changed/', fn () => $po->cancel($other));
        $this->stock->delete($extra);

        $receive = function (array $got, string $account = 'Bank') use ($po, &$id) {
            $po->receive($id, ['account' => $account, 'items' => array_map(fn ($i, $g) => ['id' => $i['id'], 'qty' => $g[0], 'total' => $g[1]], $po->show($id)['items'], $got)]);
        };
        $this->refuses('/No goods received/', fn () => $receive([[0, 0], [0, 0]]));
        // Susu datang kurang, teh tidak datang.
        $receive([[4000, 84000], [0, 15000]]);
        $this->assertEquals($milk['qty'] + 4000, $this->ing('Susu segar')['qty']);
        $this->assertSame($milk['value'] + 84000, $this->ing('Susu segar')['value']);
        $this->assertSame($tea, $this->ing('Teh hitam'));
        $this->assertSame([-84000, 84000, 'diterima'], [$this->cash->balances()[1]['balance'], $po->show($id)['total'], $po->show($id)['status']]);
        $this->balanced('2026-01-05');
        $this->refuses('/has changed/', fn () => $receive([[1, 1], [1, 1]]));
        $this->refuses('/latest entry/', fn () => $this->stock->undo($this->stock->moves($milk['id'])[0]['id']));

        $po->unreceive($id);
        $this->assertSame([0, 115000, 'dipesan'], [$this->cash->balances()[1]['balance'], $po->show($id)['total'], $po->show($id)['status']]);
        $this->assertSame([(float) $milk['qty'], $milk['value']], [(float) $this->ing('Susu segar')['qty'], $this->ing('Susu segar')['value']]);
        $receive([[5000, 100000], [100, 15000]]);
        $this->buy(['Cappuccino' => 1]);
        $this->refuses('/Stock count/', fn () => $po->unreceive($id));
        $this->assertSame('diterima', $po->show($id)['status']);
        $this->balanced('2026-01-05');
        $suppliers->delete($s);
        $this->assertSame([[], 'Toko Susu'], [$suppliers->list(), $po->show($id)['supplier']]);

        // Dibayar dari laci di shift yang sudah ditutup: tidak bisa ditarik lagi.
        $s = $suppliers->save(null, ['name' => 'Toko Susu'])['id'];
        $id = $po->save(null, ['supplier_id' => $s, 'items' => [$line($tea, 100, 15000)]], 'Bos')['id'];
        $this->assertSame('PO-260105-003', $po->show($id)['code']);
        $this->cash->transfer(['from' => 'Bank', 'amount' => 50000, 'date' => '2026-01-05']);
        $receive([[100, 15000]], 'Kas');
        $this->assertSame(35000, $this->cash->balances()[0]['balance']);
        $noncash = array_column($this->shifts->list('2026-01-05', '2026-01-05')[0]['noncash'], 'expected', 'method');
        $this->shifts->close(['counted' => 35000, 'noncash' => $noncash], $this->dina);
        $this->refuses('/closed shift/', fn () => $po->unreceive($id));
    }

    public function test_bayar_langsung(): void
    {
        $cash = ['type' => 'dine', 'method' => 'Tunai'];
        $this->refuses('/less than/', fn () => $this->buy(['Americano' => 2], [...$cash, 'received' => 1000]));
        $this->assertEquals(4000, $this->ing('Biji kopi espresso')['qty']);
        $p = $this->buy(['Americano' => 2], [...$cash, 'received' => 50000]);
        $this->assertSame([48400, 1600, 36 * 220 + 2 * 900, 'paid'], [$p['total'], $p['change'], $p['cogs'], $p['status']]);
        $this->assertSame('260105-001', $p['code']);
        $this->assertEquals(3964, $this->ing('Biji kopi espresso')['qty']);
        $this->assertSame(48400, $this->cash->balances()[0]['balance']);
        $this->assertSame('dine', $this->orders->queue()[0]['type']);
        $this->assertSame('260105-002', $this->buy(['Teh Lemon' => 1])['code']);
    }

    public function test_permintaan_bayar_dua_kali_hanya_menagih_sekali(): void
    {
        $a = $this->buy(['Americano' => 1], ['key' => 'abc']);
        $b = $this->buy(['Americano' => 1], ['key' => 'abc']);
        $this->assertSame($a['id'], $b['id']);
        $this->assertSame(24200, $this->cash->balances()[1]['balance']);
    }

    public function test_neraca_seimbang_di_setiap_tanggal(): void
    {
        $add = fn ($kind, $category, $amount, $day) => $this->cash->add(['kind' => $kind, 'category' => $category, 'account' => 'Bank', 'amount' => $amount, 'date' => "2026-01-0$day"]);
        $add('in', 'Modal pemilik', 5000000, 5);
        $add('in', 'Pinjaman diterima', 1000000, 5);
        $add('out', 'Beli peralatan', 750000, 5);
        $this->stock->in($this->ing('Susu segar')['id'], ['qty' => 3000, 'total' => 71000, 'account' => 'Kas']);
        $a = $this->buy(['Cappuccino' => 3, 'Teh Lemon' => 1], ['discount' => 7000]);
        $this->setDay(6);
        $add('out', 'Gaji karyawan', 300000, 6);
        $add('out', 'Setor pajak PB1', 5000, 6);
        $add('out', 'Ambil pribadi (prive)', 100000, 6);
        $this->cash->transfer(['from' => 'Bank', 'amount' => 200000, 'date' => '2026-01-06']);
        $this->stock->waste($this->ing('Susu segar')['id'], ['qty' => 333, 'note' => 'basi']);
        $this->stock->count($this->ing('Telur')['id'], ['qty' => 55]);
        $this->setDay(7);
        $this->orders->void($a['id'], ['reason' => 'salah input']);
        foreach ([4, 5, 6, 7] as $d) {
            $this->balanced("2026-01-0$d");
        }
        $this->assertSame(92000, $this->reports->report('2026-01-05', '2026-01-05')['profitLoss']['net']);
        $total = $this->reports->report('2026-01-05', '2026-01-07')['profitLoss'];
        $this->assertSame([0, 0, 300000], [$total['net'], $total['cogs'], $total['expense']]);
    }

    public function test_refund_mengubah_kas_dan_stok_hanya_setelah_disetujui(): void
    {
        $refunds = app(RefundService::class);
        $milk = $this->ing('Susu segar')['qty'];
        $bank = fn () => array_column($this->cash->balances(), 'balance', 'name')['Bank'];
        $sell = fn () => $this->buy(['Cappuccino' => 1], ['method' => 'QRIS']);
        [$a, $b] = [$sell(), $sell()];
        $used = $this->ing('Susu segar')['qty'];
        $this->assertLessThan($milk, $used);
        $this->assertSame($a['total'] * 2, $bank());

        $ask = fn ($o, $restock) => $refunds->request(['order_id' => $o['id'], 'reason' => 'salah', 'restock' => $restock], $this->dina)['id'];
        [$ra, $rb] = [$ask($a, true), $ask($b, false)];
        $this->assertSame([$a['total'] * 2, $used], [$bank(), $this->ing('Susu segar')['qty']]);

        // Sudah dibuat: uang kembali, bahan tetap terpakai dan tetap menjadi biaya.
        $refunds->approve($rb, $this->bos);
        $this->assertSame([$a['total'], $used], [$bank(), $this->ing('Susu segar')['qty']]);
        $this->balanced('2026-01-05');
        // Belum dibuat: bahannya kembali.
        $refunds->approve($ra, $this->bos);
        $this->assertSame(0, $bank());
        $this->assertEquals(($milk + $used) / 2, $this->ing('Susu segar')['qty']);
        $this->balanced('2026-01-05');
        $pl = $this->reports->report('2026-01-05', '2026-01-05')['profitLoss'];
        $this->assertSame([0, $b['cogs']], [$pl['net'], $pl['cogs']]);
    }

    public function test_stok_minus_lalu_belanja_tetap_seimbang(): void
    {
        $this->buy(['Croissant Mentega' => 25]);
        $this->assertEquals(-5, $this->ing('Croissant')['qty']);
        $this->stock->in($this->ing('Croissant')['id'], ['qty' => 15, 'total' => 150000, 'account' => 'Bank']);
        $this->assertEquals(10, $this->ing('Croissant')['qty']);
        $this->balanced('2026-01-05');
        foreach (DB::select('SELECT i.value, (SELECT CAST(SUM(value) AS SIGNED) FROM stock_moves WHERE ingredient_id=i.id) AS v FROM ingredients i') as $i) {
            $this->assertSame($i->value, $i->v);
        }
    }

    public function test_membatalkan_belanja(): void
    {
        $milk = $this->ing('Susu segar');
        $this->stock->in($milk['id'], ['qty' => 1000, 'total' => 25000, 'account' => 'Kas']);
        $this->stock->waste($milk['id'], ['qty' => 10]);
        [$waste, $buy] = $this->stock->moves($milk['id']);
        $this->refuses('/latest entry/', fn () => $this->stock->undo($buy['id']));
        $this->stock->undo($waste['id']);
        $this->stock->undo($buy['id']);
        $this->assertSame([$milk['qty'], $milk['value']], [$this->ing('Susu segar')['qty'], $this->ing('Susu segar')['value']]);
        $this->assertSame(0, $this->cash->balances()[0]['balance']);
    }

    public function test_input_tidak_valid_ditolak(): void
    {
        $bad = ['menu_id' => 999999, 'qty' => 1];
        $this->refuses('/No items/', fn () => $this->buy([]));
        $this->refuses('/Item/', fn () => $this->buy([], ['items' => [['menu_id' => $this->id('Americano'), 'qty' => 1], $bad]]));
        $this->refuses('/not valid/', fn () => $this->buy([], ['items' => ['x']]));
        $this->refuses('/just changed/', fn () => $this->buy(['Americano' => 1], ['expected' => 1]));
        $this->assertCount(0, $this->orders->sales('2026-01-01', '2026-12-31'));
        $cash = ['kind' => 'out', 'category' => 'Gaji karyawan', 'account' => 'Kas', 'amount' => 5, 'date' => '2026-01-05'];
        $this->refuses('/Amount/', fn () => $this->cash->add([...$cash, 'amount' => -5]));
        $this->refuses('/Date/', fn () => $this->cash->add([...$cash, 'date' => '2026-02-30']));
        $this->refuses('/future/', fn () => $this->cash->add([...$cash, 'date' => '2026-01-06']));
    }

    public function test_shift_laci_dihitung_dan_selisih_masuk_pembukuan(): void
    {
        $this->shifts->close(['counted' => 0], $this->dina);
        $this->refuses('/Open a shift/', fn () => $this->buy(['Americano' => 1]));
        $this->shifts->open(['opening' => 500000], $this->dina);
        $this->refuses('/still open/', fn () => $this->shifts->open(['opening' => 1], $this->raka));
        $this->refuses('/Dina/', fn () => $this->orders->checkout(['type' => 'takeaway', 'method' => 'QRIS', 'items' => [['menu_id' => $this->id('Americano'), 'qty' => 1]]], $this->raka));
        $cash = ['method' => 'Tunai', 'received' => 50000];
        $a = $this->buy(['Americano' => 1], $cash); // 24.200
        $this->buy(['Americano' => 1], $cash);
        $this->buy(['Americano' => 1]);
        $this->stock->in($this->ing('Telur')['id'], ['qty' => 5, 'total' => 11000, 'account' => 'Kas']);
        $this->cash->add(['kind' => 'out', 'category' => 'Internet', 'account' => 'Kas', 'amount' => 9999, 'date' => '2026-01-04']); // terjadi sebelum shift
        $this->orders->void($a['id'], ['reason' => 'salah']);
        $this->refuses('/belongs to Dina/', fn () => $this->shifts->close(['counted' => 513200], $this->raka));
        $this->refuses('/belongs to Dina/', fn () => $this->shifts->current($this->raka));
        $this->assertSame([513200, 3], [$this->shifts->current($this->dina)['expected'], array_sum(array_column($this->shifts->current($this->bos)['methods'], 'n'))]);
        $this->refuses('/does not match/', fn () => $this->shifts->close(['counted' => 510000], $this->dina));
        $this->refuses('/write the reason/', fn () => $this->shifts->close(['counted' => 513200, 'noncash' => ['QRIS' => 24199], 'note' => '  '], $this->dina));
        $before = $this->cash->balances()[0]['balance'];
        $s = $this->shifts->close(['counted' => 510000, 'noncash' => ['QRIS' => 20000], 'note' => 'kurang kembalian'], $this->bos);
        $this->assertSame([['QRIS', 24200, 20000, -4200], ['Kartu', 0, 0, 0]], array_map(fn ($m) => [$m['method'], $m['expected'], $m['counted'], $m['diff']], $s['noncash']));
        $this->assertSame([513200, -3200, 'Dina', 'Bos'], [$s['expected'], $s['diff'], $s['cashier'], $s['closed_by']]);
        $this->assertSame($before - 3200, $this->cash->balances()[0]['balance']);
        $this->balanced('2026-01-05');
        $this->refuses('/closed shift/', fn () => $this->stock->undo($this->stock->moves($this->ing('Telur')['id'])[0]['id']));
        $this->refuses('/Category/', fn () => $this->cash->add(['kind' => 'out', 'category' => 'Selisih kas', 'account' => 'Kas', 'amount' => 1, 'date' => '2026-01-05']));
        // Pembatalan sesudahnya keluar dari laci shift berikutnya; shift lama tidak berubah.
        $b = collect($this->orders->sales('2026-01-05', '2026-01-05'))->first(fn ($o) => $o['status'] === 'paid' && $o['method'] === 'Tunai');
        $this->setDay(6);
        $this->shifts->open(['opening' => 500000], $this->raka);
        $this->orders->void($b['id'], ['reason' => 'komplain']);
        [$now, $old] = $this->shifts->list('2026-01-05', '2026-01-06');
        $this->assertSame([475800, null, 510000, 513200], [$now['expected'], $now['diff'], $now['prev']['counted'], $old['expected']]);
        $this->balanced('2026-01-06');
    }

    public function test_belanja_bahan_masuk_tutup_shift_hanya_kalau_tunai(): void
    {
        $now = fn () => $this->shifts->current($this->dina);
        $start = $now();
        $po = app(PurchaseService::class);
        $supplier = app(SupplierService::class)->save(null, ['name' => 'Toko Telur'])['id'];
        $egg = $this->ing('Telur')['id'];
        $receive = function (string $account, int $total) use ($po, $supplier, $egg) {
            $id = $po->save(null, ['supplier_id' => $supplier, 'items' => [['ingredient_id' => $egg, 'qty' => 5, 'total' => $total]]], 'Bos')['id'];
            $po->receive($id, ['account' => $account, 'items' => [['id' => $po->show($id)['items'][0]['id'], 'qty' => 5, 'total' => $total]]]);
        };
        $this->stock->in($egg, ['qty' => 5, 'total' => 9000, 'account' => 'Bank']);
        $receive('Bank', 8000);
        $this->assertSame([$start['expected'], $start['drawer'], $start['noncash']], [$now()['expected'], $now()['drawer'], $now()['noncash']]);
        $this->stock->in($egg, ['qty' => 5, 'total' => 11000, 'account' => 'Kas']);
        $receive('Kas', 12000);
        $buy = collect($now()['drawer'])->firstWhere('category', 'Belanja bahan');
        $this->assertSame([$start['expected'] - 23000, 23000, 2], [$now()['expected'], $buy['amount'], $buy['n']]);
    }

    public function test_tutup_shift_mencocokkan_tiap_cara_bayar(): void
    {
        $kartu = $this->buy(['Americano' => 1], ['method' => 'Kartu']);
        foreach (['Kartu', 'QRIS', 'QRIS'] as $method) {
            $last = $this->buy(['Americano' => 1], compact('method'));
        }
        $this->refuses('/Payment method/', fn () => $this->buy(['Americano' => 1], ['method' => 'Transfer']));
        // Transaksi Transfer dari sebelum cara bayar itu dihapus tetap ikut dihitung.
        DB::table('orders')->where('id', $last['id'])->update(['method' => 'Transfer']);
        $this->orders->void($kartu['id'], ['reason' => 'salah']);
        $noncash = ['QRIS' => 24200, 'Kartu' => 24200, 'Transfer' => 24200];
        $this->refuses('/^Card, Transfer does not match/', fn () => $this->shifts->close(['counted' => 0, 'noncash' => ['QRIS' => 24200, 'Kartu' => 48400]], $this->dina));
        $this->refuses('/QRIS is not valid/', fn () => $this->shifts->close(['counted' => 0, 'noncash' => [...$noncash, 'QRIS' => -1]], $this->dina));
        $bank = $this->cash->balances()[1]['balance'];
        $s = $this->shifts->close(['counted' => 0, 'noncash' => $noncash], $this->dina);
        $this->assertSame([0, 0, 0, 0], [$s['diff'], ...array_column($s['noncash'], 'diff')]);
        $this->assertSame($bank, $this->cash->balances()[1]['balance']);
    }

    public function test_varian_mengubah_harga_dan_stok(): void
    {
        [$cup, $bean, $m] = [$this->ing('Gelas & tutup')['id'], $this->ing('Biji kopi espresso')['id'], $this->id('Americano')];
        $this->options->save(null, ['name' => 'Suhu', 'kind' => 'one', 'menus' => [$m], 'options' => [['name' => 'Es', 'price' => 0], ['name' => 'Panas', 'price' => 1000, 'recipe' => [['ingredient_id' => $cup, 'qty' => -5]]]]]);
        $this->options->save(null, ['name' => 'Tambahan', 'kind' => 'many', 'menus' => [$m], 'options' => [['name' => 'Extra shot', 'price' => 6000, 'recipe' => [['ingredient_id' => $bean, 'qty' => 18]]]]]);
        [$suhu, $extra] = $this->options->groups();
        [$es, $panas] = $suhu['options'];
        $shot = $extra['options'][0];
        $sell = fn (array $options, ?int $menu = null) => $this->orders->checkout(['type' => 'takeaway', 'method' => 'QRIS', 'items' => [['menu_id' => $menu ?? $m, 'qty' => 2, 'options' => $options]]], $this->dina);
        foreach ([[], [$es['id'], $panas['id']], [$es['id'], 999999], [$es['id'], $es['id']]] as $bad) {
            $this->refuses('/Choose/', fn () => $sell($bad));
        }
        $this->refuses('/just changed/', fn () => $sell([$es['id']], $this->id('Telur Mata Sapi')));
        $o = $sell([$panas['id'], $shot['id']]);
        $this->assertSame(2 * 29000, $o['subtotal']);
        $this->assertSame(['Panas', 'Extra shot'], array_column($o['items'][0]['options'], 'name'));
        $this->assertSame(2 * 36 * 220, $o['cogs']);
        $this->assertEquals([4000 - 72, 300], [$this->ing('Biji kopi espresso')['qty'], $this->ing('Gelas & tutup')['qty']]); // gelas tidak pernah minus dari resep
        $this->refuses('/still used/', fn () => $this->stock->delete($cup));
        $this->options->save($suhu['id'], [...$suhu, 'options' => [[...$panas, 'name' => 'Hangat']]]);
        $this->assertSame($panas['id'], $this->options->groups()[0]['options'][0]['id']);
        $this->options->delete($suhu['id']);
        $this->options->delete($extra['id']);
        $this->assertSame(44000, $sell([])['subtotal']);
        $this->assertSame('Panas', $this->orders->find($o['id'])['items'][0]['options'][0]['name']);
        $this->orders->void($o['id'], ['reason' => 'salah']);
        $this->assertEquals(4000 - 36, $this->ing('Biji kopi espresso')['qty']);
        $this->balanced('2026-01-05');
    }

    public function test_dashboard_menghitung_hari_ini(): void
    {
        $this->buy(['Americano' => 2, 'Teh Lemon' => 1]);
        $d = $this->reports->dashboard(7);
        $this->assertSame(['sales' => 62000, 'trx' => 1], array_slice($d['today'], 0, 2));
        $this->assertSame(['date' => '2026-01-05', 'value' => 62000], $d['daily'][6]);
        $this->assertSame(1, $d['hourly'][10]['value']);
        $this->assertSame(['Americano', 2], [$d['top'][0]['name'], $d['top'][0]['qty']]);
    }
}
