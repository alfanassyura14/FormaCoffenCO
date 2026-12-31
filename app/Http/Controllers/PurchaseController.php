<?php

namespace App\Http\Controllers;

use App\Services\PurchaseService;
use Illuminate\Http\Request;

class PurchaseController extends Controller
{
    public function __construct(private PurchaseService $purchases) {}

    public function index()
    {
        return $this->ok($this->purchases->list());
    }

    public function show(int $id)
    {
        return $this->ok($this->purchases->show($id));
    }

    public function store(Request $r)
    {
        return $this->ok($this->purchases->save(null, $r->json()->all(), $r->user()->name));
    }

    public function update(Request $r, int $id)
    {
        return $this->ok($this->purchases->save($id, $r->json()->all(), $r->user()->name));
    }

    public function receive(Request $r, int $id)
    {
        return $this->ok($this->purchases->receive($id, $r->json()->all()));
    }

    public function unreceive(int $id)
    {
        return $this->ok($this->purchases->unreceive($id));
    }

    public function cancel(int $id)
    {
        return $this->ok($this->purchases->cancel($id));
    }
}
