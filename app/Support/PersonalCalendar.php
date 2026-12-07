<?php

namespace App\Support;

use App\Models\Holiday;
use App\Models\Leave;
use App\Models\Meeting;
use App\Models\MeetingSession;
use App\Models\Shoot;
use App\Models\User;
use App\Notifications\MeetingNotice;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Each person's own calendar: their meetings (host, note taker or invited),
 * their shoots, their leave and the studio's holidays. The same events feed
 * the page, the reminders and the .ics subscription for Google / iPhone.
 */
class PersonalCalendar
{
    /** @return Collection<int, Meeting> */
    public static function meetingsFor(User $user): Collection
    {
        return Meeting::query()->where('cancelled', false)
            ->where(fn ($q) => $q->where('host_id', $user->id)
                ->orWhereJsonContains('note_taker_ids', $user->id)
                ->orWhereHas('attendees', fn ($a) => $a->whereKey($user->id)))
            ->with(['host:id,name', 'attendees:id,name', 'client:id,name'])
            ->get();
    }

    /**
     * Everything on this person's calendar between two days, by day.
     *
     * @return Collection<string, list<array<string, mixed>>>
     */
    public static function events(User $user, Carbon $from, Carbon $to): Collection
    {
        $events = collect();
        $meetings = self::meetingsFor($user);
        $sessions = MeetingSession::whereIn('meeting_id', $meetings->pluck('id'))
            ->whereBetween('day', [$from->toDateString(), $to->toDateString()])->get()
            ->keyBy(fn ($s) => $s->meeting_id.'|'.$s->day->toDateString());
        $names = User::pluck('name', 'id');

        foreach ($meetings as $m) {
            foreach ($m->daysBetween($from, $to) as $day) {
                $session = $sessions->get($m->id.'|'.$day->toDateString());
                $taker = $session?->note_taker_id ?? $m->noteTakerFor($day);
                $events->push([
                    'type' => 'meeting', 'day' => $day->toDateString(), 'meeting' => $m, 'session' => $session,
                    'starts' => $m->startsAt($day), 'ends' => $m->endsAt($day),
                    'title' => $m->title, 'role' => match (true) {
                        $m->host_id === $user->id => 'Hosting',
                        $taker === $user->id => 'Taking notes',
                        default => null,
                    },
                    'note_taker' => $taker ? ($names[$taker] ?? null) : null,
                    'state' => $session?->state() ?? 'planned',
                    'url' => route('meetings.session', [$m, $day->toDateString()]),
                ]);
            }
        }

        $shoots = Shoot::query()->whereHas('crew', fn ($c) => $c->where('user_id', $user->id))
            ->whereNull('cancelled_at')->whereBetween('starts_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->get();
        foreach ($shoots as $s) {
            $events->push(['type' => 'shoot', 'day' => $s->starts_at->toDateString(), 'starts' => $s->starts_at, 'ends' => $s->ends_at,
                'title' => $s->title, 'role' => 'Shoot', 'location' => $s->location, 'url' => route('my.shoots')]);
        }

        foreach (Leave::where('user_id', $user->id)->whereIn('status', [Leave::APPROVED, Leave::PENDING])
            ->where('from_date', '<=', $to->toDateString())->where('to_date', '>=', $from->toDateString())->get() as $l) {
            for ($d = $l->from_date->copy()->max($from); $d->lte($l->to_date) && $d->lte($to); $d->addDay()) {
                $events->push(['type' => 'leave', 'day' => $d->toDateString(), 'starts' => null, 'title' => $l->label().($l->status === Leave::PENDING ? ' (waiting for approval)' : ''), 'url' => route('attendance.index')]);
            }
        }

        foreach (Holiday::whereBetween('day', [$from->toDateString(), $to->toDateString()])->get() as $h) {
            $events->push(['type' => 'holiday', 'day' => $h->day->toDateString(), 'starts' => null, 'title' => $h->name, 'url' => null]);
        }

        return $events->sortBy(fn ($e) => $e['day'].' '.($e['starts']?->format('H:i') ?? '00:00'))->groupBy('day');
    }

    public static function feedUrl(User $user): string
    {
        if (! $user->calendar_token) {
            $user->forceFill(['calendar_token' => Str::random(40)])->save();
        }

        return route('calendar.feed', $user->calendar_token);
    }

    /** The .ics subscription: meetings repeat with RRULE, so Google/iPhone show the series. */
    public static function ics(User $user): string
    {
        $tz = config('app.timezone');
        $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Chakra Productions//Portal//EN', 'CALSCALE:GREGORIAN',
            'X-WR-CALNAME:Chakra – '.self::esc($user->name), 'X-WR-TIMEZONE:'.$tz, 'REFRESH-INTERVAL;VALUE=DURATION:PT1H'];
        $stamp = now()->utc()->format('Ymd\THis\Z');
        $names = User::pluck('name', 'id');

        foreach (self::meetingsFor($user) as $m) {
            $start = $m->startsAt($m->starts_on);
            $desc = collect([
                Meeting::KINDS[$m->kind] ?? null,
                $m->host ? 'Host: '.$m->host->name : null,
                ($m->note_taker_ids ? 'Notes: '.collect($m->note_taker_ids)->map(fn ($id) => $names[$id] ?? '')->filter()->implode(' / ') : null),
                $m->meeting_url ? 'Join: '.$m->meeting_url : null,
                $m->agenda,
                'Portal: '.route('meetings.session', [$m, $m->starts_on->toDateString()]),
            ])->filter()->implode("\n");

            $lines[] = 'BEGIN:VEVENT';
            $lines[] = 'UID:meeting-'.$m->id.'@chakragroups.in';
            $lines[] = 'DTSTAMP:'.$stamp;
            $lines[] = 'DTSTART;TZID='.$tz.':'.$start->format('Ymd\THis');
            $lines[] = 'DTEND;TZID='.$tz.':'.$m->endsAt($m->starts_on)->format('Ymd\THis');
            $until = $m->repeat_until ? ';UNTIL='.$m->repeat_until->copy()->endOfDay()->utc()->format('Ymd\THis\Z') : '';
            $rule = match ($m->repeat) {
                'daily' => 'FREQ=DAILY',
                'weekdays' => 'FREQ=WEEKLY;BYDAY=MO,TU,WE,TH,FR,SA',
                'weekly' => 'FREQ=WEEKLY',
                default => null,
            };
            if ($rule) {
                $lines[] = 'RRULE:'.$rule.$until;
            }
            $lines[] = 'SUMMARY:'.self::esc($m->title);
            $lines[] = 'DESCRIPTION:'.self::esc($desc);
            $where = $m->place === 'online' ? ($m->meeting_url ?: 'Online') : trim(($m->location ?: 'Office').($m->place === 'hybrid' && $m->meeting_url ? ' / '.$m->meeting_url : ''));
            $lines[] = 'LOCATION:'.self::esc($where);
            if ($m->meeting_url) {
                $lines[] = 'URL:'.$m->meeting_url;
            }
            $lines[] = 'BEGIN:VALARM';
            $lines[] = 'ACTION:DISPLAY';
            $lines[] = 'DESCRIPTION:'.self::esc($m->title);
            $lines[] = 'TRIGGER:-PT'.max(0, (int) $m->remind_minutes).'M';
            $lines[] = 'END:VALARM';
            $lines[] = 'END:VEVENT';
        }

        $from = today()->subDays(30);
        $to = today()->addDays(120);
        foreach (self::events($user, $from, $to)->flatten(1)->whereIn('type', ['shoot', 'leave', 'holiday']) as $e) {
            $lines[] = 'BEGIN:VEVENT';
            $lines[] = 'UID:'.$e['type'].'-'.md5($e['day'].$e['title']).'-'.$user->id.'@chakragroups.in';
            $lines[] = 'DTSTAMP:'.$stamp;
            if ($e['starts']) {
                $lines[] = 'DTSTART;TZID='.$tz.':'.$e['starts']->format('Ymd\THis');
                $lines[] = 'DTEND;TZID='.$tz.':'.($e['ends'] ?? $e['starts']->copy()->addHours(4))->format('Ymd\THis');
            } else {
                $lines[] = 'DTSTART;VALUE=DATE:'.Carbon::parse($e['day'])->format('Ymd');
                $lines[] = 'DTEND;VALUE=DATE:'.Carbon::parse($e['day'])->addDay()->format('Ymd');
            }
            $lines[] = 'SUMMARY:'.self::esc(($e['type'] === 'shoot' ? '🎬 ' : '').$e['title']);
            if (! empty($e['location'])) {
                $lines[] = 'LOCATION:'.self::esc($e['location']);
            }
            $lines[] = 'END:VEVENT';
        }

        $lines[] = 'END:VCALENDAR';

        return implode("\r\n", array_map([self::class, 'fold'], $lines))."\r\n";
    }

    /**
     * Reminders: a few minutes before a meeting, everyone on it gets a push
     * (and the note taker is told it is their turn). Runs after page views
     * and from meetings:remind -- at most once a minute.
     */
    public static function remind(): int
    {
        if (! Cache::add('meetings-remind-tick', true, 55)) {
            return 0;
        }

        $sent = 0;
        $now = now();
        $meetings = Meeting::where('cancelled', false)->with('attendees')->get()->filter(fn (Meeting $m) => $m->occursOn(today()));
        foreach ($meetings as $m) {
            $start = $m->startsAt(today());
            if ($now->lt($start->copy()->subMinutes(max(1, (int) $m->remind_minutes))) || $now->gt($start)) {
                continue;
            }
            $session = $m->sessionOn(today());
            if ($session->reminded_at || $session->skipped) {
                continue;
            }
            $session->forceFill(['reminded_at' => $now])->save();

            $url = route('meetings.session', [$m, today()->toDateString()]);
            $where = Meeting::PLACES[$m->place] ?? '';
            foreach ($m->people() as $person) {
                $body = $start->format('g:i A').' · '.$where.($person->id === $session->note_taker_id ? ' · You are taking notes today' : '')
                    .($person->id === $m->host_id ? ' · You are hosting' : '');
                Notification::send($person, new MeetingNotice($m->title.' starts at '.$start->format('g:i A'), $body, $url, 'meeting-'.$session->id));
                $sent++;
            }
        }

        return $sent;
    }

    private static function esc(string $text): string
    {
        return str_replace(["\\", ';', ',', "\r\n", "\n"], ['\\\\', '\;', '\,', '\n', '\n'], $text);
    }

    private static function fold(string $line): string
    {
        if (strlen($line) <= 74) {
            return $line;
        }
        $out = '';
        while (strlen($line) > 74) {
            $cut = 74;
            while ($cut > 0 && (ord($line[$cut]) & 0xC0) === 0x80) {
                $cut--;
            }
            $out .= substr($line, 0, $cut)."\r\n ";
            $line = substr($line, $cut);
        }

        return $out.$line;
    }
}
