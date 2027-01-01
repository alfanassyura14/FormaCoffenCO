<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * @property int $id
 * @property string $username
 * @property string $name
 * @property string $role
 * @property bool $active
 * @property list<string>|null $menus
 */
class User extends Authenticatable
{
    /** Yang tersimpan => yang tampil. Hanya admin yang punya hak khusus; peran lain dibedakan oleh menu yang dipilihkan. Daftar yang sama ada di resources/js/nav.js. */
    public const ROLES = ['kasir' => 'Cashier', 'barista' => 'Barista', 'headbar' => 'Head Bar', 'kitchen' => 'Kitchen', 'purchasing' => 'Purchasing', 'admin' => 'Admin'];

    /** Menu yang bisa diberikan ke akun selain admin. Pengguna tidak termasuk, supaya tidak ada yang bisa menaikkan haknya sendiri. */
    public const MENUS = ['kasir', 'barista', 'dashboard', 'refund', 'laporan', 'absen', 'jadwal', 'cuti', 'stok', 'po', 'menu', 'supplier', 'setelan'];

    /** Akses awal semua peran selain admin. */
    private const DEFAULT_MENUS = ['kasir', 'barista', 'dashboard', 'refund', 'absen', 'jadwal', 'cuti', 'stok', 'po'];

    public $timestamps = false;

    protected $fillable = ['username', 'name', 'role', 'password', 'active', 'menus'];

    protected $hidden = ['password'];

    protected function casts(): array
    {
        return ['password' => 'hashed', 'active' => 'boolean', 'menus' => 'array'];
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    /** @return list<string> menu yang boleh dibuka */
    public function menus(): array
    {
        return $this->isAdmin() ? [...self::MENUS, 'pengguna'] : ($this->menus ?? self::DEFAULT_MENUS);
    }

    public function summary(): array
    {
        return [...$this->only('id', 'username', 'name', 'role'), 'menus' => $this->menus()];
    }
}
