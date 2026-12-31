<?php

namespace App\Services;

use App\Support\Input;
use Illuminate\Support\Facades\DB;

class SupplierService extends Service
{
    public function list(): array
    {
        return $this->all('SELECT id, name, phone FROM suppliers WHERE deleted=0 ORDER BY name');
    }

    public function save(?int $id, array $b): array
    {
        return $this->tx(function () use ($id, $b) {
            $name = Input::text($b['name'] ?? null, 'Supplier name', required: true, max: 80);
            $phone = Input::text($b['phone'] ?? null, 'Phone number', max: 30);
            if ($phone !== '' && ! preg_match('/^\+?[0-9][0-9 ()-]{4,}$/D', $phone)) {
                $this->fail('The phone number may only contain digits, at least 5');
            }
            if ($this->get('SELECT 1 FROM suppliers WHERE name=? AND deleted=0 AND id<>?', $name, $id ?? 0)) {
                $this->fail('This supplier already exists');
            }
            if ($id) {
                $this->find($id);
                $this->run('UPDATE suppliers SET name=?, phone=? WHERE id=?', $name, $phone, $id);
            }

            return ['id' => $id ?? DB::table('suppliers')->insertGetId(compact('name', 'phone'))];
        });
    }

    /** Hanya ditandai terhapus, supaya riwayat purchase order-nya tetap punya nama. */
    public function delete(int $id): void
    {
        $this->tx(function () use ($id) {
            $this->find($id);
            if ($this->get("SELECT 1 FROM purchases WHERE supplier_id=? AND status='dipesan'", $id)) {
                $this->fail('The supplier still has a purchase order that has not been received', 409);
            }
            $this->run('UPDATE suppliers SET deleted=1 WHERE id=?', $id);
        });
    }

    public function find(int $id): array
    {
        return $this->get('SELECT * FROM suppliers WHERE id=? AND deleted=0', $id) ?? $this->fail('Supplier not found', 404);
    }
}
