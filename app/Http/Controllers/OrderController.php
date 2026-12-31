<?php

namespace App\Http\Controllers;

use App\Services\OrderService;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function __construct(private OrderService $orders) {}

    public function index(Request $r)
    {
        return $this->ok($this->orders->sales($r->query('from'), $r->query('to')));
    }

    public function store(Request $r)
    {
        return $this->ok($this->orders->checkout($r->json()->all(), $r->user()));
    }

    public function void(Request $r, int $id)
    {
        return $this->ok($this->orders->void($id, $r->json()->all()));
    }

    public function queue()
    {
        return $this->ok($this->orders->queue());
    }

    public function done(Request $r)
    {
        return $this->ok($this->orders->setDone($r->json('ids'), (bool) $r->json('done')));
    }
}
