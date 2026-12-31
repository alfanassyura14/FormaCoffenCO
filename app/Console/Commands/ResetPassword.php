<?php

namespace App\Console\Commands;

use App\Exceptions\UserError;
use App\Services\UserService;
use Illuminate\Console\Command;

class ResetPassword extends Command
{
    protected $signature = 'pos:reset-password';

    protected $description = 'Ganti password kalau admin lupa';

    public function handle(UserService $users): int
    {
        $this->line('Pengguna: '.(implode(', ', array_map(fn ($u) => "{$u['username']} ({$u['role']})", $users->list())) ?: 'belum ada'));
        try {
            $users->resetPassword((string) $this->ask('Username'), (string) $this->secret('Password baru (minimal 8 karakter)'));
        } catch (UserError $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->info('Password sudah diganti.');

        return self::SUCCESS;
    }
}
