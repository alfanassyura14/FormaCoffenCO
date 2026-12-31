<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;

/** Controller hanya meneruskan permintaan; aturan dan pemeriksaan input ada di App\Services. */
abstract class Controller
{
    protected function ok(mixed $data = null): JsonResponse
    {
        return response()->json($data ?? ['ok' => true]);
    }
}
