<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Meeting;
use App\Models\MeetingSession;
use App\Models\User;
use App\Notifications\MeetingNotice;
use App\Support\PersonalCalendar;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class MeetingController extends Controller
{
    /** My calendar: the next two weeks (or any two weeks), today first. */
    public function calendar(Request $request): View
    {
        $me = $this->staff($request);
        try {
            $from = $request->filled('from') ? Carbon::parse($request->query('from'))->startOfDay() : today();
        } catch (\Throwable) {
            $from = today();
        }
        $to = $from->copy()->addDays(13);

        return view('calendar.index', [
            'from' => $from,
            'to' => $to,
            'events' => PersonalCalendar::events($me, $from, $to),
            'feedUrl' => PersonalCalendar::feedUrl($me),
        ]);
    }

    public function create(Request $request): View
    {
        $this->staff($request);

        return view('calendar.meeting-form', ['meeting' => new Meeting([
            'kind' => $request->query('kind', 'team'), 'place' => 'office', 'repeat' => 'none',
            'starts_on' => $request->query('day', today()->toDateString()), 'start_time' => '09:30', 'end_time' => '10:30',
            'remind_minutes' => 10, 'host_id' => $request->user()->id,
        ])] + $this->formData());
    }

    public function store(Request $request): RedirectResponse
    {
        $me = $this->staff($request);
        $data = $this->validated($request);
        $meeting = Meeting::create($data + ['created_by_id' => $me->id]);
        $meeting->attendees()->sync($request->input('attendee_ids', []));
        $this->tell($meeting, 'New: '.$meeting->title, $me);

        return redirect()->route('calendar.index')->with('status', 'Meeting added to everyone\'s calendar.');
    }

    public function edit(Request $request, Meeting $meeting): View
    {
        abort_unless($meeting->canManage($this->staff($request)), 403);

        return view('calendar.meeting-form', ['meeting' => $meeting->load('attendees')] + $this->formData());
    }

    public function update(Request $request, Meeting $meeting): RedirectResponse
    {
        $me = $this->staff($request);
        abort_unless($meeting->canManage($me), 403);
        $meeting->update($this->validated($request));
        $meeting->attendees()->sync($request->input('attendee_ids', []));
        $this->tell($meeting->fresh('attendees'), 'Changed: '.$meeting->title, $me);

        return redirect()->route('calendar.index')->with('status', 'Meeting updated.');
    }

    public function destroy(Request $request, Meeting $meeting): RedirectResponse
    {
        $me = $this->staff($request);
        abort_unless($meeting->canManage($me), 403);
        $meeting->update(['cancelled' => true]);
        $this->tell($meeting, 'Cancelled: '.$meeting->title, $me);

        return redirect()->route('calendar.index')->with('status', 'Meeting cancelled.');
    }

    /** One day of a meeting: start, end, notes. */
    public function session(Request $request, Meeting $meeting, string $day): View
    {
        $me = $this->staff($request);
        $date = Carbon::parse($day)->startOfDay();
        abort_unless($me->isAdmin() || $meeting->involves($me), 403);
        abort_unless($meeting->occursOn($date) || MeetingSession::where('meeting_id', $meeting->id)->where('day', $date->toDateString())->exists(), 404);

        $session = MeetingSession::where('meeting_id', $meeting->id)->where('day', $date->toDateString())->first()
            ?? new MeetingSession(['meeting_id' => $meeting->id, 'day' => $date, 'note_taker_id' => $meeting->noteTakerFor($date)]);

        return view('calendar.session', [
            'meeting' => $meeting->load('host', 'attendees', 'client'),
            'session' => $session,
            'day' => $date,
            'canRun' => $this->canRun($me, $meeting, $session),
            'canManage' => $meeting->canManage($me),
            'people' => $meeting->people(),
            'earlier' => MeetingSession::where('meeting_id', $meeting->id)->where('day', '<', $date->toDateString())
                ->whereNotNull('notes')->latest('day')->limit(5)->get(),
        ]);
    }

    public function act(Request $request, Meeting $meeting, string $day): RedirectResponse
    {
        $me = $this->staff($request);
        $date = Carbon::parse($day)->startOfDay();
        $data = $request->validate(['action' => ['required', Rule::in(['start', 'end', 'skip', 'unskip', 'note_taker'])], 'note_taker_id' => ['nullable', 'exists:users,id']]);
        $session = $meeting->sessionOn($date);
        abort_unless($this->canRun($me, $meeting, $session), 403);

        match ($data['action']) {
            'start' => $session->forceFill(['started_at' => $session->started_at ?? now(), 'started_by_id' => $session->started_by_id ?? $me->id, 'skipped' => false])->save(),
            'end' => $session->forceFill(['started_at' => $session->started_at ?? now(), 'ended_at' => now(), 'ended_by_id' => $me->id])->save(),
            'skip' => $session->forceFill(['skipped' => true])->save(),
            'unskip' => $session->forceFill(['skipped' => false])->save(),
            'note_taker' => $session->forceFill(['note_taker_id' => $data['note_taker_id'] ?? null])->save(),
        };

        return back()->with('status', match ($data['action']) {
            'start' => 'Meeting started at '.$session->started_at->format('g:i A').'.',
            'end' => 'Meeting ended at '.$session->ended_at->format('g:i A').' ('.$session->durationMinutes().' min).',
            'skip' => 'Marked as not held today.',
            'unskip' => 'Back on.',
            default => 'Note taker changed.',
        });
    }

    /** Notes autosave (JSON). Anyone in the meeting may write them. */
    public function notes(Request $request, Meeting $meeting, string $day): JsonResponse
    {
        $me = $this->staff($request);
        abort_unless($me->isAdmin() || $meeting->involves($me), 403);
        $data = $request->validate(['notes' => ['nullable', 'string', 'max:60000']]);
        $session = $meeting->sessionOn(Carbon::parse($day)->startOfDay());
        $session->forceFill(['notes' => $data['notes'], 'notes_by_id' => $me->id, 'notes_at' => now()])->save();

        return response()->json(['saved' => $session->notes_at->format('g:i:s A'), 'by' => $me->name]);
    }

    public function feed(string $token): Response
    {
        $user = User::where('calendar_token', $token)->firstOrFail();

        return response(PersonalCalendar::ics($user), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'inline; filename="chakra-calendar.ics"',
        ]);
    }

    public function resetFeed(Request $request): RedirectResponse
    {
        $request->user()->forceFill(['calendar_token' => null])->save();
        PersonalCalendar::feedUrl($request->user());

        return back()->with('status', 'New calendar link made. The old one stops working; add the new one to your phone.');
    }

    private function canRun(User $me, Meeting $meeting, MeetingSession $session): bool
    {
        return $me->isAdmin() || $meeting->host_id === $me->id || $session->note_taker_id === $me->id
            || in_array($me->id, $meeting->note_taker_ids ?? [], true);
    }

    private function tell(Meeting $meeting, string $title, User $except): void
    {
        $people = $meeting->people()->reject(fn ($u) => $u->id === $except->id);
        if ($people->isNotEmpty()) {
            Notification::send($people, new MeetingNotice($title,
                $meeting->starts_on->format('D j M').' · '.$meeting->timeLabel().' · '.(Meeting::REPEATS[$meeting->repeat] ?? ''),
                route('calendar.index'), 'meeting-change-'.$meeting->id));
        }
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'kind' => ['required', Rule::in(array_keys(Meeting::KINDS))],
            'client_id' => ['nullable', 'exists:clients,id'],
            'host_id' => ['nullable', 'exists:users,id'],
            'note_taker_ids' => ['nullable', 'array'],
            'note_taker_ids.*' => ['integer', 'exists:users,id'],
            'attendee_ids' => ['nullable', 'array'],
            'attendee_ids.*' => ['integer', 'exists:users,id'],
            'place' => ['required', Rule::in(array_keys(Meeting::PLACES))],
            'location' => ['nullable', 'string', 'max:200'],
            'meeting_url' => ['nullable', 'url', 'max:500'],
            'starts_on' => ['required', 'date'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'repeat' => ['required', Rule::in(array_keys(Meeting::REPEATS))],
            'repeat_until' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'remind_minutes' => ['required', 'integer', 'min:0', 'max:1440'],
            'agenda' => ['nullable', 'string', 'max:5000'],
        ]);
        $data['note_taker_ids'] = array_values(array_map('intval', $data['note_taker_ids'] ?? []));
        unset($data['attendee_ids']);

        return $data;
    }

    private function formData(): array
    {
        return [
            'staff' => User::where('role', '!=', User::ROLE_CLIENT)->orderBy('name')->get(['id', 'name']),
            'clients' => Client::where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ];
    }

    private function staff(Request $request): User
    {
        abort_if($request->user()->isClient(), 403);

        return $request->user();
    }
}
