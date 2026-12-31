<?php

namespace App\Http\Controllers;

use App\Services\StockService;
use Illuminate\Http\Request;

class StockController extends Controller
{
    public function __construct(private StockService $stock) {}

    public function index()
    {
        return $this->ok($this->stock->ingredients());
    }

    public function store(Request $r)
    {
        return $this->ok($this->stock->save(null, $r->json()->all()));
    }

    public function update(Request $r, int $id)
    {
        return $this->ok($this->stock->save($id, $r->json()->all()));
    }

    public function destroy(int $id)
    {
        return $this->ok($this->stock->delete($id));
    }

    public function in(Request $r, int $id)
    {
        return $this->ok($this->stock->in($id, $r->json()->all()));
    }

    public function waste(Request $r, int $id)
    {
        return $this->ok($this->stock->waste($id, $r->json()->all()));
    }

    public function count(Request $r, int $id)
    {
        return $this->ok($this->stock->count($id, $r->json()->all()));
    }

    public function moves(Request $r)
    {
        return $this->ok($this->stock->moves($r->integer('ingredient') ?: null));
    }

    public function undo(int $id)
    {
        return $this->ok($this->stock->undo($id));
    }
}
