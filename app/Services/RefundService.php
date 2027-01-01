<?php

namespace App\Services;

use App\Models\User;
use App\Support\Input;
use Illuminate\Support\Facades\DB;

/** Pengembalian uang satu transaksi penuh. Diajukan kasir, dan baru mengubah kas dan stok setelah disetujui admin. */
class RefundService extends Service
{
    private const SELECT = 'SELECT r.*, o.code, o.customer, o.type, o.total, o.method, o.paid_at, o.cashier FROM refunds r JOIN orders o ON o.id=r.order_id';

    public function __construct(private OrderService $orders) {}

    /**
     * Yang diajukan di rentang tanggal ini (bawaannya hari ini). Yang menunggu selalu ikut dan paling atas, kapan pun diajukan.
     * Admin melihat semua, yang lain hanya pengajuannya sendiri.
     */
    public function list(User $user, mixed $from = null, mixed $to = null): array
    {
        $span = $this->span(Input::date($from ?? $this->today()), Input::date($to ?? $this->today()));
        $sql = self::SELECT." WHERE (r.status='menunggu' OR r.requested_at BETWEEN ? AND ?)";
        $order = " ORDER BY r.status='menunggu' DESC, r.id DESC";

        return array_map(self::row(...), $user->isAdmin() ? $this->all($sql.$order, ...$span) : $this->all($sql.' AND r.user_id=?'.$order, ...[...$span, $user->id]));
    }

    public function show(int $id, User $user): array
    {
        $r = $this->get(self::SELECT.' WHERE r.id=?', $id);
        if (! $r || (! $user->isAdmin() && $r['user_id'] !== $user->id)) {
            $this->fail('Refund not found', 404);
        }

        return [...self::row($r), 'order' => $this->orders->find($r['order_id'])];
    }

    public function waiting(): int
    {
        return $this->sum("SELECT COUNT(*) AS v FROM refunds WHERE status='menunggu'");
    }

    /** Harus dicari dan hasilnya sedikit, supaya kasir tidak bisa menjumlahkan penjualan sebelum menghitung laci. */
    public function search(mixed $q): array
    {
        $q = Input::text($q, 'Search', max: 60);
        if (mb_strlen($q) < 3) {
            return [];
        }
        $like = '%'.addcslashes($q, '%_\\').'%';
        $ids = $this->all("SELECT id FROM orders o WHERE status='paid' AND (code LIKE ? OR customer LIKE ?) AND NOT EXISTS (SELECT 1 FROM refunds r WHERE r.order_id=o.id AND r.status='menunggu') ORDER BY id DESC LIMIT 8", $like, $like);

        return array_map(fn ($r) => $this->orders->find($r['id']), $ids);
    }

    /** Pengajuan dari admin langsung disetujui. */
    public function request(array $b, User $user): array
    {
        return $this->tx(function () use ($b, $user) {
            $o = $this->get('SELECT id, status FROM orders WHERE id=?', Input::int($b['order_id'] ?? null, 'Transaction', 1)) ?? $this->fail('Transaction not found', 404);
            if ($o['status'] !== 'paid') {
                $this->fail('This transaction has already been refunded', 409);
            }
            if ($this->get("SELECT 1 FROM refunds WHERE order_id=? AND status='menunggu'", $o['id'])) {
                $this->fail('This transaction already has a refund waiting for approval', 409);
            }
            $id = DB::table('refunds')->insertGetId([
                'order_id' => $o['id'], 'reason' => Input::text($b['reason'] ?? null, 'Reason', required: true),
                'restock' => is_bool($b['restock'] ?? null) ? $b['restock'] : $this->fail('Choose whether the order has been made'),
                'user_id' => $user->id, 'requested_by' => $user->name, 'requested_at' => $this->now(),
            ]);

            return $user->isAdmin() ? $this->approve($id, $user) : $this->show($id, $user);
        });
    }

    public function approve(int $id, User $admin): array
    {
        return $this->tx(function () use ($id, $admin) {
            $r = $this->pending($id, $admin);
            $this->orders->void($r['order_id'], ['reason' => $r['reason']], (bool) $r['restock']);

            return $this->decide($id, 'disetujui', $admin);
        });
    }

    public function reject(int $id, array $b, User $admin): array
    {
        return $this->tx(function () use ($id, $b, $admin) {
            $this->pending($id, $admin);

            return $this->decide($id, 'ditolak', $admin, Input::text($b['note'] ?? null, 'Reason', required: true));
        });
    }

    private function pending(int $id, User $admin): array
    {
        if (! $admin->isAdmin()) {
            $this->fail('Only an admin can approve or reject a refund', 403);
        }
        $r = $this->get('SELECT * FROM refunds WHERE id=?', $id) ?? $this->fail('Refund not found', 404);

        return $r['status'] === 'menunggu' ? $r : $this->fail('This refund has already been decided', 409);
    }

    private function decide(int $id, string $status, User $admin, string $note = ''): array
    {
        DB::table('refunds')->where('id', $id)->update(['status' => $status, 'decided_by' => $admin->name, 'decided_at' => $this->now(), 'note' => $note]);

        return $this->show($id, $admin);
    }

    private static function row(array $r): array
    {
        return [...$r, 'restock' => (bool) $r['restock']];
    }
}
