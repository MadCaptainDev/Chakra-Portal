<?php

namespace App\Http\Controllers;

use App\Models\AttendanceLog;
use App\Models\Holiday;
use App\Models\Leave;
use App\Models\User;
use App\Notifications\MeetingNotice;
use App\Support\AttendanceBook;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Attendance: my month, "I'm in / I'm leaving", leave and comp-off requests,
 * and (admins) the whole team with approvals, holidays and joining dates.
 */
class AttendanceController extends Controller
{
    public function index(Request $request): View
    {
        $me = $request->user();
        abort_if($me->isClient(), 403);
        $user = $me;
        if ($request->filled('user') && $me->isAdmin()) {
            $user = User::findOrFail($request->integer('user'));
        }
        $month = $this->month($request);
        $days = AttendanceBook::days($user, $month->copy()->startOfMonth(), $month->copy()->endOfMonth());

        return view('attendance.index', [
            'user' => $user,
            'viewingOther' => $user->id !== $me->id,
            'month' => $month,
            'days' => $days,
            'summary' => AttendanceBook::summary($days),
            'compOff' => AttendanceBook::compOff($user),
            'today' => AttendanceLog::where('user_id', $user->id)->where('day', today()->toDateString())->first(),
            'leaves' => Leave::where('user_id', $user->id)->latest('from_date')->limit(20)->get(),
            'joined' => AttendanceBook::joinedOn($user),
        ]);
    }

    public function tap(Request $request): RedirectResponse
    {
        abort_if($request->user()->isClient(), 403);
        $data = $request->validate(['action' => ['required', Rule::in(['in', 'out'])], 'where' => ['nullable', Rule::in(array_keys(AttendanceLog::PLACES))]]);
        $log = AttendanceBook::tap($request->user(), $data['action'], $data['where'] ?? null);

        return back()->with('status', $data['action'] === 'in'
            ? 'Marked in at '.$log->in_at->format('g:i A').'.'
            : 'Marked out at '.$log->out_at->format('g:i A').'.');
    }

    public function applyLeave(Request $request): RedirectResponse
    {
        $me = $request->user();
        abort_if($me->isClient(), 403);
        $data = $this->leaveData($request);

        if ($data['kind'] === 'comp_off') {
            $balance = AttendanceBook::compOff($me)['balance'];
            $want = $data['half_day'] ? 0.5 : Carbon::parse($data['from_date'])->diffInDays(Carbon::parse($data['to_date'])) + 1;
            if ($want > $balance) {
                return back()->withErrors(['kind' => "You have {$balance} comp off day(s); this asks for {$want}."])->withInput();
            }
        }

        $leave = Leave::create($data + ['user_id' => $me->id, 'status' => Leave::PENDING, 'created_by_id' => $me->id]);

        Notification::send(User::where('role', User::ROLE_ADMIN)->get(), new MeetingNotice(
            "{$me->name} asked for ".strtolower($leave->label()),
            $leave->from_date->format('j M').($leave->days() > 1 ? ' – '.$leave->to_date->format('j M') : '').($leave->reason ? ' · '.$leave->reason : ''),
            route('attendance.team'), 'leave-'.$leave->id,
        ));

        return back()->with('status', 'Leave request sent for approval.');
    }

    public function cancelLeave(Request $request, Leave $leave): RedirectResponse
    {
        $me = $request->user();
        abort_unless($me->isAdmin() || ($leave->user_id === $me->id && $leave->status === Leave::PENDING), 403);
        $leave->delete();

        return back()->with('status', 'Leave removed.');
    }

    public function team(Request $request): View
    {
        $month = $this->month($request);
        $people = AttendanceBook::people();
        $grid = $people->map(fn (User $u) => [
            'user' => $u,
            'days' => $days = AttendanceBook::days($u, $month->copy()->startOfMonth(), $month->copy()->endOfMonth()),
            'summary' => AttendanceBook::summary($days),
            'comp' => AttendanceBook::compOff($u),
            'joined' => AttendanceBook::joinedOn($u),
            // Today is shown whatever month is being viewed.
            'today' => AttendanceBook::days($u, today(), today())->first(),
        ]);

        return view('attendance.team', [
            'month' => $month,
            'grid' => $grid,
            'people' => $people,
            'pending' => Leave::where('status', Leave::PENDING)->with('user:id,name')->orderBy('from_date')->get(),
            'recent' => Leave::where('status', '!=', Leave::PENDING)->with('user:id,name')->latest('from_date')->limit(15)->get(),
            'holidays' => Holiday::orderByDesc('day')->limit(30)->get(),
            'todayLogs' => AttendanceLog::where('day', today()->toDateString())->get()->keyBy('user_id'),
        ]);
    }

    public function decide(Request $request, Leave $leave): RedirectResponse
    {
        $data = $request->validate(['decision' => ['required', Rule::in([Leave::APPROVED, Leave::REJECTED])], 'note' => ['nullable', 'string', 'max:255']]);
        $leave->forceFill(['status' => $data['decision'], 'decided_by_id' => $request->user()->id, 'decided_at' => now(), 'decision_note' => $data['note'] ?? null])->save();

        Notification::send($leave->user, new MeetingNotice(
            $leave->label().' '.($data['decision'] === Leave::APPROVED ? 'approved' : 'not approved'),
            $leave->from_date->format('j M').($leave->days() > 1 ? ' – '.$leave->to_date->format('j M') : '').(! empty($data['note']) ? ' · '.$data['note'] : ''),
            route('attendance.index'), 'leave-'.$leave->id,
        ));

        return back()->with('status', $leave->user->name.': '.strtolower($leave->label()).' '.$data['decision'].'.');
    }

    public function addLeave(Request $request): RedirectResponse
    {
        $data = $this->leaveData($request) + $request->validate(['user_id' => ['required', 'exists:users,id']]);
        Leave::create($data + ['status' => Leave::APPROVED, 'decided_by_id' => $request->user()->id, 'decided_at' => now(), 'created_by_id' => $request->user()->id]);

        return back()->with('status', 'Leave added.');
    }

    public function holiday(Request $request): RedirectResponse
    {
        $data = $request->validate(['day' => ['required', 'date'], 'name' => ['required', 'string', 'max:100']]);
        Holiday::updateOrCreate(['day' => $data['day']], ['name' => $data['name']]);

        return back()->with('status', 'Holiday saved.');
    }

    public function removeHoliday(Holiday $holiday): RedirectResponse
    {
        $holiday->delete();

        return back()->with('status', 'Holiday removed.');
    }

    public function joined(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate(['joined_on' => ['nullable', 'date']]);
        $user->forceFill(['joined_on' => $data['joined_on'] ?? null])->save();

        return back()->with('status', $user->name.' joining date saved.');
    }

    /** An admin marking someone present on a day they forgot (or correcting). */
    public function mark(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate(['day' => ['required', 'date', 'before_or_equal:today'], 'present' => ['required', 'boolean']]);
        if ($data['present']) {
            AttendanceLog::updateOrCreate(['user_id' => $user->id, 'day' => $data['day']],
                ['in_at' => Carbon::parse($data['day'].' 09:30'), 'note' => 'Marked present by '.$request->user()->name, 'marked_by_id' => $request->user()->id]);
        } else {
            AttendanceLog::where('user_id', $user->id)->where('day', $data['day'])->delete();
        }

        return back()->with('status', 'Saved.');
    }

    private function leaveData(Request $request): array
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(Leave::KINDS))],
            'from_date' => ['required', 'date'],
            'to_date' => ['nullable', 'date', 'after_or_equal:from_date'],
            'half_day' => ['nullable', 'boolean'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);
        $data['to_date'] = $data['to_date'] ?? $data['from_date'];
        $data['half_day'] = (bool) ($data['half_day'] ?? false);
        if ($data['half_day']) {
            $data['to_date'] = $data['from_date'];
        }

        return $data;
    }

    private function month(Request $request): Carbon
    {
        try {
            return $request->filled('month') ? Carbon::parse($request->query('month').'-01')->startOfMonth() : now()->startOfMonth();
        } catch (\Throwable) {
            return now()->startOfMonth();
        }
    }
}
