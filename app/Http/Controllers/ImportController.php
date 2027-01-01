<?php

namespace App\Http\Controllers;

use App\Services\ImportService;
use Illuminate\Http\Request;

/** Isi permintaan adalah file Excel atau CSV apa adanya. Tanpa ?save=1 hanya diperiksa. */
class ImportController extends Controller
{
    public function __construct(private ImportService $import) {}

    public function template(string $kind)
    {
        return response($this->import->template($kind), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => "attachment; filename=template-$kind.xlsx", 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function menu(Request $r)
    {
        return $this->ok($this->import->menu($r->getContent(), $r->boolean('save')));
    }

    public function users(Request $r)
    {
        return $this->ok($this->import->users($r->getContent(), $r->boolean('save')));
    }

    public function ingredients(Request $r)
    {
        return $this->ok($this->import->ingredients($r->getContent(), $r->boolean('save')));
    }
}
