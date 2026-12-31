<?php

namespace App\Http\Controllers;

use App\Services\UserService;
use Illuminate\Http\Request;

class UserController extends Controller
{
    public function __construct(private UserService $users) {}

    public function index()
    {
        return $this->ok($this->users->list());
    }

    public function store(Request $r)
    {
        return $this->ok($this->users->save(null, $r->json()->all()));
    }

    public function update(Request $r, int $id)
    {
        return $this->ok($this->users->save($id, $r->json()->all()));
    }

    public function destroy(Request $r, int $id)
    {
        return $this->ok($this->users->delete($id, $r->user()));
    }
}
