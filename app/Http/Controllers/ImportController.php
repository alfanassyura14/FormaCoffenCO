<?php

namespace App\Http\Controllers;

use App\Services\ImportService;
use Illuminate\Http\Request;

/** Isi permintaan adalah file CSV apa adanya. Tanpa ?save=1 hanya diperiksa. */
class ImportController extends Controller
{
    public function __construct(private ImportService $import) {}

    public function menu(Request $r)
    {
        return $this->ok($this->import->menu($r->getContent(), $r->boolean('save')));
    }

    public function ingredients(Request $r)
    {
        return $this->ok($this->import->ingredients($r->getContent(), $r->boolean('save')));
    }
}
