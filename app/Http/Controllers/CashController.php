<?php

namespace App\Http\Controllers;

use App\Services\CashService;
use Illuminate\Http\Request;

class CashController extends Controller
{
    public function __construct(private CashService $cash) {}

    public function index(Request $r)
    {
        return $this->ok(['rows' => $this->cash->list($r->query('from'), $r->query('to')), 'balances' => $this->cash->balances()]);
    }

    public function store(Request $r)
    {
        return $this->ok($this->cash->add($r->json()->all()));
    }

    public function transfer(Request $r)
    {
        return $this->ok($this->cash->transfer($r->json()->all()));
    }

    public function destroy(int $id)
    {
        return $this->ok($this->cash->delete($id));
    }
}
