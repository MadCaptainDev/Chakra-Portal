<?php

namespace App\Http\Controllers;

use App\Support\ClientHealth;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Client health: every active client scored 0-100, worst first, with the one
 * reason to act on. Money is part of the score, so admins and the accountant
 * only (User::canSeeMoney).
 */
class ClientHealthController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->canSeeMoney(), 403);

        $healths = ClientHealth::all();
        $weekAgo = ClientHealth::remember($healths);

        return view('client-health.index', [
            'healths' => $healths,
            'weekAgo' => $weekAgo,
            'counts' => $healths->countBy('band'),
        ]);
    }
}
