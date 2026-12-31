<?php

namespace App\Http\Controllers;

use App\Services\MenuService;
use Illuminate\Http\Request;

class MenuController extends Controller
{
    public function __construct(private MenuService $menu) {}

    public function store(Request $r)
    {
        return $this->ok($this->menu->save(null, $r->json()->all()));
    }

    public function update(Request $r, int $id)
    {
        return $this->ok($this->menu->save($id, $r->json()->all()));
    }

    public function active(Request $r, int $id)
    {
        return $this->ok($this->menu->setActive($id, (bool) $r->json('active')));
    }

    public function destroy(int $id)
    {
        return $this->ok($this->menu->delete($id));
    }

    public function photo(int $id)
    {
        $p = $this->menu->photo($id);

        return response($p['data'], 200, ['Content-Type' => $p['type'], 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, max-age=31536000, immutable']);
    }

    public function setPhoto(Request $r, int $id)
    {
        return $this->ok($this->menu->setPhoto($id, $r->getContent()));
    }

    public function removePhoto(int $id)
    {
        return $this->ok($this->menu->removePhoto($id));
    }
}
