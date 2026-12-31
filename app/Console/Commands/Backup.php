<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

class Backup extends Command
{
    protected $signature = 'pos:backup';

    protected $description = 'Salin seluruh data ke folder backup';

    public function handle(): int
    {
        $db = config('database.connections.mysql');
        File::ensureDirectoryExists(base_path('backup'));
        $out = base_path('backup/'.$db['database'].'-'.now()->format('Y-m-d-His').'.sql');
        $r = Process::env(['MYSQL_PWD' => $db['password']])->timeout(600)->run([
            config('pos.mysqldump'), '--host='.$db['host'], '--port='.$db['port'], '--user='.$db['username'],
            '--single-transaction', '--hex-blob', '--no-tablespaces', '--result-file='.$out, $db['database'],
        ]);
        if ($r->failed()) {
            File::delete($out);
            $this->error('Cadangan gagal: '.trim($r->errorOutput()));

            return self::FAILURE;
        }
        $this->info('Cadangan tersimpan: '.$out);

        return self::SUCCESS;
    }
}
