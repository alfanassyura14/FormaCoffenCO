<?php

namespace App\Http\Controllers;

use App\Services\ScheduleService;
use Illuminate\Http\Request;

class ScheduleController extends Controller
{
    public function __construct(private ScheduleService $schedules) {}

    public function show(Request $r)
    {
        return $this->ok($this->schedules->show($r->query('date')));
    }

    public function save(Request $r)
    {
        return $this->ok($this->schedules->save($r->json()->all()));
    }

    public function shifts(Request $r)
    {
        return $this->ok($this->schedules->saveShifts($r->json('shifts')));
    }

    public function copy(Request $r)
    {
        return $this->ok($this->schedules->copy($r->json('date')));
    }
}
