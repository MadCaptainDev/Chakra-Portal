<?php

namespace App\Http\Controllers;

use App\Models\Script;
use App\Models\Shoot;
use App\Models\ShootCrew;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Throwable;

/**
 * A month at a glance -- every shoot, by date.
 *
 * The page is drawn in the browser from one month of shoots (see shoot()),
 * so moving between months, picking a day, filtering and switching between
 * calendar and list all happen without a reload. The same URL with
 * ?format=json hands back just that month, which is what the arrows fetch.
 */
class ShootCalendarController extends Controller
{
    public function index(Request $request): View|JsonResponse
    {
        $month = $this->resolveMonth($request->query('month'));
        $payload = $this->month($month, $request->user()->id);

        if ($request->query('format') === 'json' || $request->wantsJson()) {
            return response()->json($payload);
        }

        return view('shoots.calendar', [
            'month' => $month,
            'payload' => $payload,
        ]);
    }

    /** @return array<string, mixed> */
    private function month(Carbon $month, int $userId): array
    {
        $shoots = Shoot::query()
            ->with(['client', 'crew.user', 'scripts:id,status'])
            ->whereDate('starts_at', '>=', $month->copy()->startOfMonth()->toDateString())
            ->whereDate('starts_at', '<=', $month->copy()->endOfMonth()->toDateString())
            ->orderBy('starts_at')
            ->orderBy('id')
            ->get();

        return [
            'month' => $month->format('Y-m'),
            'label' => $month->format('F Y'),
            'today' => now()->toDateString(),
            'shoots' => $shoots->map(fn (Shoot $shoot) => $this->shoot($shoot, $userId))->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function shoot(Shoot $shoot, int $userId): array
    {
        $starts = $shoot->starts_at;
        $ends = $shoot->ends_at;
        $minutes = $ends && $ends->gt($starts) ? (int) $starts->diffInMinutes($ends) : null;

        $closed = in_array($shoot->status, [Shoot::STATUS_COMPLETED, Shoot::STATUS_CANCELLED], true);
        $script = match (true) {
            $shoot->scripts->isEmpty() => 'none',
            $shoot->scripts->contains(fn (Script $s) => ! in_array($s->status, Script::CLOSED_STATUSES, true)) => 'open',
            default => 'approved',
        };

        return [
            'id' => $shoot->id,
            'date' => $starts->toDateString(),
            'time' => $starts->format('H:i'),
            'ends' => $ends?->format('H:i'),
            'duration' => $minutes === null ? null : $this->duration($minutes),
            'title' => $shoot->title,
            'short' => $shoot->shortTitle(),
            'client' => $shoot->client?->name,
            'location' => $shoot->location,
            'status' => $shoot->status,
            'status_label' => Shoot::STATUSES[$shoot->status] ?? ucfirst((string) $shoot->status),
            'script' => $script,
            // Only worth flagging on a shoot that is still going to happen.
            'script_pending' => ! $closed && $starts->isFuture() && $script !== 'approved',
            'past' => $starts->lt(now()->startOfDay()),
            'crew' => $shoot->crew
                ->filter(fn (ShootCrew $row) => $row->user !== null)
                ->map(fn (ShootCrew $row) => [
                    'name' => $row->user->name,
                    'initials' => $this->initials($row->user->name),
                ])->values()->all(),
            'mine' => $shoot->crew->contains(fn (ShootCrew $row) => $row->user_id === $userId),
            'url' => route('shoots.show', $shoot),
        ];
    }

    private function duration(int $minutes): string
    {
        $h = intdiv($minutes, 60);
        $m = $minutes % 60;

        return match (true) {
            $h === 0 => $m.' min',
            $m === 0 => $h.' hr'.($h === 1 ? '' : 's'),
            default => $h.'h '.$m.'m',
        };
    }

    private function initials(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];
        $letters = array_map(fn (string $p) => mb_substr($p, 0, 1), array_slice(array_filter($parts), 0, 2));

        return mb_strtoupper(implode('', $letters)) ?: '?';
    }

    private function resolveMonth(?string $value): Carbon
    {
        if (! $value) {
            return now()->startOfMonth();
        }

        try {
            return Carbon::parse(strlen($value) === 7 ? $value.'-01' : $value)->startOfMonth();
        } catch (Throwable) {
            return now()->startOfMonth();
        }
    }
}
