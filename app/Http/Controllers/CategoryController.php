<?php

namespace App\Http\Controllers;

use App\Services\MenuService;
use Illuminate\Http\Request;

class CategoryController extends Controller
{
    public function __construct(private MenuService $menu) {}

    public function store(Request $r)
    {
        return $this->ok($this->menu->saveCategory(null, $r->json()->all()));
    }

    public function update(Request $r, int $id)
    {
        return $this->ok($this->menu->saveCategory($id, $r->json()->all()));
    }

    public function destroy(int $id)
    {
        return $this->ok($this->menu->deleteCategory($id));
    }
}
