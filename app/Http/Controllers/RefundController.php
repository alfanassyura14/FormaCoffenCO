<?php

namespace App\Http\Controllers;

use App\Services\RefundService;
use Illuminate\Http\Request;

class RefundController extends Controller
{
    public function __construct(private RefundService $refunds) {}

    public function index(Request $r)
    {
        return $this->ok($this->refunds->list($r->user(), $r->query('from'), $r->query('to')));
    }

    public function show(Request $r, int $id)
    {
        return $this->ok($this->refunds->show($id, $r->user()));
    }

    public function search(Request $r)
    {
        return $this->ok($this->refunds->search($r->query('q')));
    }

    public function store(Request $r)
    {
        return $this->ok($this->refunds->request($r->json()->all(), $r->user()));
    }

    public function approve(Request $r, int $id)
    {
        return $this->ok($this->refunds->approve($id, $r->user()));
    }

    public function reject(Request $r, int $id)
    {
        return $this->ok($this->refunds->reject($id, $r->json()->all(), $r->user()));
    }
}
