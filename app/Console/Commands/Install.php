<?php

namespace App\Console\Commands;

use App\Services\UserService;
use App\Support\Database;
use Illuminate\Console\Command;

class Install extends Command
{
    protected $signature = 'pos:install';

    protected $description = 'Siapkan database dan data awal (aman dijalankan ulang)';

    public function handle(UserService $users): int
    {
        $this->info('Database: '.Database::ensure());

        if ($this->call('migrate', ['--seed' => true, '--force' => true]) !== self::SUCCESS) {
            return self::FAILURE;
        }
        if (! $users->empty()) {
            return self::SUCCESS;
        }
        $this->warn('Belum ada akun admin.');

        return $this->input->isInteractive() ? $this->call('pos:buat-admin') : self::SUCCESS;
    }
}
