<?php

namespace App\Http\Controllers;

use App\Support\Turnaround;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Shoot to posted: where videos spend their time, and what is stuck now. */
class TurnaroundController extends Controller
{
    public function index(Request $request): View
    {
        $days = in_array((int) $request->query('days'), [7, 30, 90], true) ? (int) $request->query('days') : 30;
        $videos = Turnaround::posted(now()->subDays($days)->startOfDay(), now());

        return view('turnaround.index', [
            'days' => $days,
            'videos' => $videos,
            'summary' => Turnaround::summary($videos),
            'editors' => Turnaround::by($videos, 'editor'),
            'clients' => Turnaround::by($videos, 'client'),
            'waiting' => Turnaround::waiting(now()),
        ]);
    }
}
