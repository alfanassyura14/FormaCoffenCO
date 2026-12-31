<?php

namespace App\Console\Commands;

use App\Support\Database;
use Illuminate\Console\Command;

class Install extends Command
{
    protected $signature = 'pos:install';

    protected $description = 'Siapkan database dan data awal (aman dijalankan ulang)';

    public function handle(): int
    {
        $this->info('Database: '.Database::ensure());

        return $this->call('migrate', ['--seed' => true, '--force' => true]);
    }
}
