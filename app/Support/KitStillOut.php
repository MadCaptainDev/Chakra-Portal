<?php

namespace App\Support;

use App\Models\Shoot;
use App\Models\ShootKit;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Kit that left the office for a shoot that is over -- wrapped, called off,
 * or from an earlier day -- and was never checked back in.
 *
 * One definition for the "Kit still out" card on Shoots (with whose hands
 * it is in) and the "Bring the kit back" list on My Shoots, so a shoot never
 * drops off the crew's screen while its kit is still out.
 */
class KitStillOut
{
    /** @return Builder<ShootKit> */
    public static function query(?User $for = null): Builder
    {
        return ShootKit::query()
            ->whereNotNull('checked_out_at')
            ->whereNull('returned_at')
            ->whereHas('shoot', fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->where('status', Shoot::STATUS_CANCELLED)
                ->orWhereNotNull('finished_at')
                ->orWhere('starts_at', '<', now()->startOfDay())))
            ->when($for, fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->where('checked_out_by_id', $for->id)
                ->orWhereHas('shoot.crew', fn (Builder $c) => $c->where('user_id', $for->id))));
    }

    /**
     * Grouped by shoot, oldest first: each with its lines, who took them and
     * since when.
     *
     * @return Collection<int, array{shoot: Shoot, lines: Collection<int, ShootKit>, takenBy: string, since: \Illuminate\Support\Carbon}>
     */
    public static function byShoot(?User $for = null): Collection
    {
        return self::query($for)
            ->with(['item:id,name', 'checkedOutBy:id,name', 'shoot.client:id,name'])
            ->orderBy('checked_out_at')
            ->get()
            ->groupBy('shoot_id')
            ->map(fn (Collection $lines) => [
                'shoot' => $lines->first()->shoot,
                'lines' => $lines->sortBy(fn (ShootKit $l) => $l->item?->name)->values(),
                'takenBy' => $lines->map(fn (ShootKit $l) => $l->checkedOutBy?->name)->filter()->unique()->implode(', ') ?: 'Someone',
                'since' => $lines->min('checked_out_at'),
            ])
            ->values();
    }
}
