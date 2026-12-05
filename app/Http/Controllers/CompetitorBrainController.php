<?php

namespace App\Http\Controllers;

use App\Models\CompetitorAccount;
use App\Models\CompetitorBrainLog;
use App\Models\CompetitorBrainNote;
use App\Models\CompetitorReel;
use App\Services\Competitors\BrainQueue;
use App\Services\Competitors\CompetitorAnalysisException;
use App\Services\Competitors\CompetitorBrain;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The competitor brain's own page: what it believes (notes by category,
 * strongest first), how it learned it (the log), what is still waiting, and
 * a box to ask it a question. See CompetitorBrain and BrainQueue.
 */
class CompetitorBrainController extends Controller
{
    public function show(Request $request): View
    {
        BrainQueue::nudge();
        $account = $request->filled('account') ? CompetitorAccount::query()->find($request->integer('account')) : null;

        $notes = CompetitorBrainNote::query()->active()->for($account?->id)->with('account')
            ->orderByDesc('strength')->orderByDesc('last_confirmed_at')->get();
        $evidence = CompetitorReel::query()->with(['account', 'analysis'])
            ->whereIn('id', $notes->pluck('evidence')->flatten()->filter()->unique()->values())->get()->keyBy('id');

        return view('competitors.brain', [
            'account' => $account,
            'works' => $notes->where('category', '!=', 'avoid')->take(5)->values(),
            'flat' => $notes->where('category', 'avoid')->take(3)->values(),
            'evidence' => $evidence,
            'topReels' => CompetitorReel::query()->with(['account', 'analysis'])
                ->whereHas('analysis', fn ($q) => $q->whereNotNull('transcript'))
                ->when($account, fn ($q) => $q->where('competitor_account_id', $account->id))
                ->highestViewsFirst()->limit(10)->get(),
            'pausedUntil' => BrainQueue::pausedUntil(),
            'canScript' => $request->user()->can('scripts.create'),
            'clients' => $request->user()->can('scripts.create')
                ? \App\Models\Client::query()->orderBy('name')->get(['id', 'name', 'display_name']) : collect(),
            'accounts' => CompetitorAccount::query()->orderBy('username')->get(),
            'notes' => $notes->groupBy('category'),
            'log' => CompetitorBrainLog::query()->with(['account', 'reel', 'user'])
                ->when($account, fn ($q) => $q->where(fn ($w) => $w->where('competitor_account_id', $account->id)->orWhereNull('competitor_account_id')))
                ->latest('id')->limit(80)->get(),
            'studied' => CompetitorReel::query()->whereHas('analysis', fn ($q) => $q->whereNotNull('transcript'))
                ->when($account, fn ($q) => $q->where('competitor_account_id', $account->id))->count(),
            'pending' => BrainQueue::pendingCount($account),
            'busy' => BrainQueue::busy(),
            'answer' => session('brain_answer'),
        ]);
    }

    /** Turn learning on for an account: every reel with a fresh link gets scripted and learned from. */
    public function learn(CompetitorAccount $competitor): RedirectResponse
    {
        $competitor->forceFill(['learning_requested_at' => now()])->save();
        $waiting = BrainQueue::pendingCount($competitor);
        BrainQueue::nudge();

        return back()->with('status', $waiting
            ? "The brain is learning from {$waiting} ".\Illuminate\Support\Str::plural('reel', $waiting).' of @'.$competitor->username.', one by one (a minute or two each). Keep this page open to keep it going.'
            : 'Nothing new to learn from @'.$competitor->username.'. Press Scrape now to fetch its latest reels first.');
    }

    public function ask(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'question' => ['required', 'string', 'max:1000'],
            'account' => ['nullable', 'integer', 'exists:competitor_accounts,id'],
        ]);

        try {
            $answer = CompetitorBrain::ask($data['question'], isset($data['account']) ? CompetitorAccount::find($data['account']) : null, $request->user());
        } catch (CompetitorAnalysisException $e) {
            return back()->withInput()->with('status', $e->getMessage());
        }

        return back()->withInput()->with('brain_answer', ['question' => $data['question'], 'answer' => $answer]);
    }

    /** A reel script for a client, from what the brain knows. Saved as a Draft, never sent. */
    public function writeScript(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('scripts.create'), 403);
        $data = $request->validate([
            'client_id' => ['required', 'integer', 'exists:clients,id'],
            'focus' => ['nullable', 'string', 'max:1500'],
        ]);

        try {
            $script = CompetitorBrain::writeScript(\App\Models\Client::findOrFail($data['client_id']), trim((string) ($data['focus'] ?? '')), $request->user());
        } catch (\Throwable $e) {
            if (! $e instanceof CompetitorAnalysisException && ! $e instanceof \App\Tools\ToolException) {
                report($e);
            }

            return back()->withInput()->with('status', 'Could not write the script: '.BrainQueue::plain($e->getMessage()));
        }

        return redirect()->route('scripts.edit', $script)->with('status', 'Draft written from the competitor brain. Edit it, then send it as usual.');
    }

    /** Merge duplicate notes now instead of waiting for the next few reels. */
    public function tidy(): RedirectResponse
    {
        try {
            $merged = CompetitorBrain::tidy();
        } catch (\Throwable $e) {
            return back()->with('status', 'Could not tidy the notes: '.BrainQueue::plain($e->getMessage()));
        }

        return back()->with('status', $merged ? "Merged {$merged} duplicate ".\Illuminate\Support\Str::plural('note', $merged).'.' : 'No duplicate notes found.');
    }

    /** A wrong or stale note: retire it by hand. Logged. */
    public function retire(Request $request, CompetitorBrainNote $note): RedirectResponse
    {
        $note->forceFill(['status' => 'retired'])->save();
        CompetitorBrainLog::write('retired', $note->insight, ['competitor_account_id' => $note->competitor_account_id, 'competitor_brain_note_id' => $note->id, 'user_id' => $request->user()->id], 'Retired by '.$request->user()->name);

        return back()->with('status', 'Note retired.');
    }
}
