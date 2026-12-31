<?php

namespace App\Http\Controllers;

use App\Services\SettingService;
use App\Services\UserService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    public function __construct(private UserService $users, private SettingService $settings) {}

    public function show(Request $r)
    {
        return $this->ok([
            'user' => $r->user()?->active ? $r->user()->summary() : null,
            'setup' => $this->users->needsSetup(),
            'name' => $this->settings->settings()['name'],
            'demo' => config('pos.demo') ? array_map(fn ($u) => ['username' => $u['username'], 'password' => $u['password'], 'role' => $u['role']], config('pos.demo_users')) : null,
        ]);
    }

    public function setup(Request $r)
    {
        return $this->ok(['user' => $this->users->setup($r->json()->all())->summary()]);
    }

    public function login(Request $r)
    {
        return $this->ok(['user' => $this->users->login($r->json()->all())->summary()]);
    }

    public function logout(Request $r)
    {
        Auth::logout();
        $r->session()->invalidate();
        $r->session()->regenerateToken();

        return $this->ok();
    }

    public function password(Request $r)
    {
        return $this->ok($this->users->changePassword($r->user(), $r->json()->all()));
    }
}
