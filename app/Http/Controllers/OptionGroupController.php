<?php

namespace App\Http\Controllers;

use App\Services\OptionService;
use Illuminate\Http\Request;

class OptionGroupController extends Controller
{
    public function __construct(private OptionService $options) {}

    public function store(Request $r)
    {
        return $this->ok($this->options->save(null, $r->json()->all()));
    }

    public function update(Request $r, int $id)
    {
        return $this->ok($this->options->save($id, $r->json()->all()));
    }

    public function destroy(int $id)
    {
        return $this->ok($this->options->delete($id));
    }
}
