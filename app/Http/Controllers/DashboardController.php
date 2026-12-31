<?php

namespace App\Http\Controllers;

use App\Services\ReportService;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __construct(private ReportService $reports) {}

    public function __invoke(Request $r)
    {
        return $this->ok($this->reports->dashboard($r->integer('days', 14)));
    }
}
