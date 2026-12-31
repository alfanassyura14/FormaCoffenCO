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
    /** Menu yang bisa diberikan ke akun kasir. Pengguna tidak termasuk, supaya tidak ada yang bisa menaikkan haknya sendiri. */
    public const MENUS = ['kasir', 'barista', 'dashboard', 'refund', 'laporan', 'absen', 'jadwal', 'cuti', 'stok', 'po', 'menu', 'supplier', 'setelan'];

    private const DEFAULT_MENUS = ['kasir', 'barista', 'refund', 'absen', 'jadwal', 'cuti'];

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
