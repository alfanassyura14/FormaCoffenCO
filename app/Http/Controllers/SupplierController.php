<?php

namespace App\Http\Controllers;

use App\Services\SupplierService;
use Illuminate\Http\Request;

class SupplierController extends Controller
{
    public function __construct(private SupplierService $suppliers) {}

    public function index()
    {
        return $this->ok($this->suppliers->list());
    }

    public function store(Request $r)
    {
        return $this->ok($this->suppliers->save(null, $r->json()->all()));
    }

    public function update(Request $r, int $id)
    {
        return $this->ok($this->suppliers->save($id, $r->json()->all()));
    }

    public function destroy(int $id)
    {
        return $this->ok($this->suppliers->delete($id));
    }
}
