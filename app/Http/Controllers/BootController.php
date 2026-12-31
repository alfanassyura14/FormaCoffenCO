<?php

namespace App\Http\Controllers;

use App\Http\Middleware\EndOldSession;
use App\Services\CashService;
use App\Services\MenuService;
use App\Services\OptionService;
use App\Services\SettingService;
use App\Services\ShiftService;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

class BootController extends Controller
{
    public function __construct(private SettingService $settings, private MenuService $menu, private OptionService $options, private ShiftService $shifts) {}

    /** Semua yang dibutuhkan tampilan saat dibuka. Resep dan HPP hanya untuk yang boleh membuka Menu. */
    public function __invoke(Request $r)
    {
        $user = $r->user();
        $menu = $this->menu->list();
        $groups = $this->options->groups();
        if (! in_array('menu', $user->menus(), true)) {
            $menu = array_map(fn ($m) => Arr::except($m, ['recipe', 'hpp']), $menu);
            $groups = array_map(fn ($g) => [...$g, 'options' => array_map(fn ($o) => Arr::except($o, ['recipe']), $g['options'])], $groups);
        }

        return $this->ok([
            'user' => $user->summary(), 'session_left' => EndOldSession::left(), 'shift' => $this->shifts->status($user), 'groups' => $groups, 'settings' => $this->settings->settings(),
            'categories' => $this->menu->categories(), 'demo' => config('pos.demo'), 'arts' => MenuService::ARTS, 'menu' => $menu,
            ...(in_array('laporan', $user->menus(), true) ? ['cashCategories' => ['in' => CashService::manualCategories('in'), 'out' => CashService::manualCategories('out')]] : []),
        ]);
    }
}
