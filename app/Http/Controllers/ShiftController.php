<?php

namespace App\Http\Controllers;

use App\Services\ShiftService;
use Illuminate\Http\Request;

class ShiftController extends Controller
{
    public function __construct(private ShiftService $shifts) {}

    public function index(Request $r)
    {
        return $this->ok($this->shifts->list($r->query('from'), $r->query('to')));
    }

    public function current(Request $r)
    {
        return $this->ok($this->shifts->current($r->user()));
    }

    public function open(Request $r)
    {
        return $this->ok($this->shifts->open($r->json()->all(), $r->user()));
    }

    public function close(Request $r)
    {
        return $this->ok($this->shifts->close($r->json()->all(), $r->user()));
    }
}
