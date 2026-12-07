<?php

namespace App\Models;

use App\Models\Concerns\DateOnly;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class Meeting extends Model
{
    use DateOnly;

    protected function startsOn(): Attribute
    {
        return self::dateOnly();
    }

    protected function repeatUntil(): Attribute
    {
        return self::dateOnly();
    }

    public const KINDS = [
        'status' => 'Status meeting',
        'client' => 'Client meeting',
        'team' => 'Team discussion',
        'other' => 'Other',
    ];

    public const PLACES = ['office' => 'In office', 'online' => 'Online', 'hybrid' => 'Office + online'];

    /** Mon-Sat is the studio week, so "weekdays" means Monday to Saturday. */
    public const REPEATS = ['none' => 'Does not repeat', 'daily' => 'Every day', 'weekdays' => 'Mon – Sat', 'weekly' => 'Every week'];

    protected $fillable = ['title', 'kind', 'client_id', 'host_id', 'note_taker_ids', 'place', 'location', 'meeting_url',
        'starts_on', 'start_time', 'end_time', 'repeat', 'repeat_until', 'remind_minutes', 'agenda', 'cancelled', 'created_by_id'];

    protected $casts = ['note_taker_ids' => 'array', 'cancelled' => 'boolean'];

    public function host(): BelongsTo
    {
        return $this->belongsTo(User::class, 'host_id');
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function attendees(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(MeetingSession::class);
    }

    /** Everyone it is on the calendar of: host, note takers, attendees. */
    public function people(): Collection
    {
        $ids = collect($this->attendees->pluck('id'))->push($this->host_id)->merge($this->note_taker_ids ?? [])->filter()->unique();

        return User::whereKey($ids)->get();
    }

    public function involves(User $user): bool
    {
        return $this->host_id === $user->id
            || in_array($user->id, $this->note_taker_ids ?? [], true)
            || $this->attendees->contains('id', $user->id);
    }

    public function canManage(User $user): bool
    {
        return $user->isAdmin() || $this->host_id === $user->id || $this->created_by_id === $user->id;
    }

    public function occursOn(Carbon $day): bool
    {
        if ($this->cancelled || $day->lt($this->starts_on) || ($this->repeat_until && $day->gt($this->repeat_until))) {
            return false;
        }

        return match ($this->repeat) {
            'daily' => true,
            'weekdays' => ! $day->isSunday(),
            'weekly' => $day->dayOfWeek === $this->starts_on->dayOfWeek,
            default => $day->isSameDay($this->starts_on),
        };
    }

    /** @return list<Carbon> */
    public function daysBetween(Carbon $from, Carbon $to): array
    {
        $days = [];
        for ($d = $from->copy()->startOfDay(); $d->lte($to); $d->addDay()) {
            if ($this->occursOn($d)) {
                $days[] = $d->copy();
            }
        }

        return $days;
    }

    public function startsAt(Carbon $day): Carbon
    {
        return Carbon::parse($day->toDateString().' '.$this->start_time);
    }

    public function endsAt(Carbon $day): Carbon
    {
        return Carbon::parse($day->toDateString().' '.$this->end_time);
    }

    /** Whose turn it is to take notes that day: the list rotates per meeting. */
    public function noteTakerFor(Carbon $day): ?int
    {
        $ids = array_values($this->note_taker_ids ?? []);
        if (count($ids) <= 1) {
            return $ids[0] ?? null;
        }
        $n = count($this->daysBetween($this->starts_on, $day->copy()->subDay()));

        return $ids[$n % count($ids)];
    }

    /** The session row for a day, made on first need. */
    public function sessionOn(Carbon $day): MeetingSession
    {
        return MeetingSession::firstOrCreate(
            ['meeting_id' => $this->id, 'day' => $day->toDateString()],
            ['note_taker_id' => $this->noteTakerFor($day)],
        );
    }

    public function timeLabel(): string
    {
        return Carbon::parse($this->start_time)->format('g:i A').' – '.Carbon::parse($this->end_time)->format('g:i A');
    }
}
