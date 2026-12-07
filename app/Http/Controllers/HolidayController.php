<?php

namespace App\Http\Controllers;

use App\Models\Holiday;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Studio holidays: days nobody is expected at work. Working one earns a comp off. */
class HolidayController extends Controller
{
    public function index(Request $request): View
    {
        $year = (int) $request->query('year', now()->year);

        return view('holidays.index', [
            'year' => $year,
            'holidays' => Holiday::whereYear('day', $year)->orderBy('day')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['day' => ['required', 'date'], 'name' => ['required', 'string', 'max:100']]);
        Holiday::updateOrCreate(['day' => $data['day']], ['name' => $data['name']]);

        return back()->with('status', 'Holiday saved.');
    }

    public function destroy(Holiday $holiday): RedirectResponse
    {
        $holiday->delete();

        return back()->with('status', 'Holiday removed.');
    }
}
