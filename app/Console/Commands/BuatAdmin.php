<?php

namespace App\Console\Commands;

use App\Exceptions\UserError;
use App\Services\UserService;
use Illuminate\Console\Command;

/** Tidak ada pendaftaran di aplikasi: admin pertama hanya bisa dibuat dari server. */
class BuatAdmin extends Command
{
    protected $signature = 'pos:buat-admin';

    protected $description = 'Buat akun admin';

    public function handle(UserService $users): int
    {
        $v = [
            'role' => 'admin',
            'name' => (string) $this->ask('Nama'),
            'username' => (string) $this->ask('Username'),
            'password' => (string) $this->secret('Password (minimal 8 karakter)'),
        ];
        if ($v['password'] !== (string) $this->secret('Ulangi password')) {
            $this->error('Kedua password tidak sama.');

            return self::FAILURE;
        }
        try {
            $users->save(null, $v);
        } catch (UserError $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->info('Akun admin sudah dibuat. Silakan masuk dari aplikasi.');

        return self::SUCCESS;
    }
}
