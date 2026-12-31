<?php

namespace App\Http\Controllers;

use App\Services\AttendanceService;
use Illuminate\Http\Request;

class AttendanceController extends Controller
{
    public function __construct(private AttendanceService $attendance) {}

    public function mine(Request $r)
    {
        return $this->ok($this->attendance->mine($r->user()));
    }

    public function clock(Request $r)
    {
        return $this->ok($this->attendance->clock($r->json()->all(), $r->user()));
    }

    public function team(Request $r)
    {
        return $this->ok($this->attendance->team($r->query('from'), $r->query('to')));
    }

    public function photo(int $id, string $kind)
    {
        return response($this->attendance->photo($id, $kind), 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function people()
    {
        return $this->ok($this->attendance->people());
    }

    public function register(Request $r, int $id)
    {
        return $this->ok($this->attendance->register($id, $r->json()->all(), $r->user()));
    }

    public function forget(int $id)
    {
        return $this->ok($this->attendance->forget($id));
    }
}
