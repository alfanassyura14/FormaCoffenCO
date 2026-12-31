<?php

namespace App\Http\Controllers;

use App\Services\SettingService;
use Illuminate\Http\Request;

class SettingController extends Controller
{
    public function __construct(private SettingService $settings) {}

    public function update(Request $r)
    {
        return $this->ok($this->settings->save($r->json()->all()));
    }
}
