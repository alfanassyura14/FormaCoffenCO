<?php

namespace App\Http\Controllers;

use App\Services\LeaveService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\HeaderUtils;

class LeaveController extends Controller
{
    public function __construct(private LeaveService $leaves) {}

    public function index(Request $r)
    {
        return $this->ok($this->leaves->list($r->user()));
    }

    public function show(Request $r, int $id)
    {
        return $this->ok($this->leaves->show($id, $r->user()));
    }

    public function file(Request $r, int $id, int $file)
    {
        $f = $this->leaves->file($id, $file, $r->user());

        return response($f['data'], 200, [
            'Content-Type' => $f['type'], 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
            'Content-Disposition' => HeaderUtils::makeDisposition('inline', $f['name'], preg_replace('/[^A-Za-z0-9._ -]/', '_', $f['name'])),
        ]);
    }

    public function store(Request $r)
    {
        return $this->ok($this->leaves->request($r->json()->all(), $r->user()));
    }

    public function cancel(Request $r, int $id)
    {
        return $this->ok($this->leaves->cancel($id, $r->user()));
    }

    public function approve(Request $r, int $id)
    {
        return $this->ok($this->leaves->approve($id, $r->user()));
    }

    public function reject(Request $r, int $id)
    {
        return $this->ok($this->leaves->reject($id, $r->json()->all(), $r->user()));
    }
}
