<?php

namespace Tests;

use App\Support\Database;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function beforeRefreshingDatabase(): void
    {
        // Pengaman: tes mengosongkan database, jadi hanya boleh jalan di database khusus tes.
        if (! str_ends_with(config('database.connections.mysql.database'), '_test')) {
            throw new \RuntimeException('Tes harus memakai database berakhiran _test.');
        }
        static $ready = false;
        $ready = $ready || Database::ensure();
    }
}
