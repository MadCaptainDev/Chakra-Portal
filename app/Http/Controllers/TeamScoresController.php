<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Scorecard;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/** Every employee's traffic light side by side (admins). */
class TeamScoresController extends Controller
{
    public function index(Request $request): View
    {
        try {
            $month = $request->filled('month') ? Carbon::parse($request->query('month').'-01')->startOfMonth() : Scorecard::lastMonth();
        } catch (\Throwable) {
            $month = Scorecard::lastMonth();
        }

        $cards = User::query()->where('role', User::ROLE_EMPLOYEE)->orderBy('name')->get()
            ->filter(fn (User $u) => $u->logsWork())
            ->map(fn (User $u) => ['user' => $u, 'card' => Scorecard::for($u, $month)])
            ->sortBy(fn ($r) => $r['card']['pct'] ?? 999)
            ->values();

        return view('team-scores.index', ['month' => $month, 'cards' => $cards]);
    }
}
