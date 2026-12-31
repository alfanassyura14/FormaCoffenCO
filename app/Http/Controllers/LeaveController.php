<?php

namespace App\Http\Controllers;

use App\Services\LeaveService;
use Illuminate\Http\Request;

class LeaveController extends Controller
{
    public function __construct(private LeaveService $leaves) {}

    public function index(Request $r)
    {
        return $this->ok($this->leaves->list($r->user()));
    }

    public function show(Request $r, int $id)
    {
        return $this->ok($this->leaves->show($id, $r->user()));
    }

    public function store(Request $r)
    {
        return $this->ok($this->leaves->request($r->json()->all(), $r->user()));
    }

    public function cancel(Request $r, int $id)
    {
        return $this->ok($this->leaves->cancel($id, $r->user()));
    }

    public function approve(Request $r, int $id)
    {
        return $this->ok($this->leaves->approve($id, $r->user()));
    }

    public function reject(Request $r, int $id)
    {
        return $this->ok($this->leaves->reject($id, $r->json()->all(), $r->user()));
    }
}
