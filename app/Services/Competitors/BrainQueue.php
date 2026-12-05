<?php

namespace App\Services\Competitors;

use App\Models\CompetitorAccount;
use App\Models\CompetitorBrainLog;
use App\Models\CompetitorBrainNote;
use App\Models\CompetitorReel;
use App\Models\CompetitorReelAnalysis;
use App\Models\CompetitorSetting;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

/**
 * Feeds the brain one reel at a time: take its script (ReelAnalysis), then
 * learn from it (CompetitorBrain::learnFrom).
 *
 * This host has no queue worker and its cron is not firing, so the work
 * moves on from page views: while a Competitors or Brain page is open it
 * reloads, each load calls nudge(), and nudge() runs the next step after the
 * response (defer) under a single lease -- one step at a time, never two.
 * `php artisan competitors:learn` does the same in a loop from SSH.
 *
 * Only accounts someone pressed "Learn from all reels" on are scripted
 * (learning_requested_at), so a Gemini bill never starts on its own.
 */
class BrainQueue
{
    private const LEASE = 'competitor-brain-lease';

    private const LEASE_MINUTES = 8;

    /** After a rate limit, page views leave Gemini alone for a while. */
    private const PAUSE = 'competitor-brain-paused';

    private const PAUSE_MINUTES = 10;

    /** A followed account not scraped for this long gets scraped again on its own. */
    public const SCRAPE_EVERY_DAYS = 7;

    /** Notes learned since the last tidy before the brain merges duplicates. */
    public const TIDY_AFTER = 8;

    private const TIDIED = 'competitor-brain-tidied-after-log';

    /** Reels still to script, for accounts that asked to learn. */
    public static function pendingScripts(?CompetitorAccount $account = null)
    {
        return CompetitorReel::query()->needsScript()
            ->whereHas('account', fn ($q) => $q->whereNotNull('learning_requested_at'))
            ->when($account, fn ($q) => $q->where('competitor_account_id', $account->id))
            ->highestViewsFirst();
    }

    /** Scripts the brain has not learned from yet. */
    public static function pendingLearning(?CompetitorAccount $account = null)
    {
        return CompetitorReelAnalysis::query()->whereNotNull('transcript')->whereNull('learned_at')
            ->when($account, fn ($q) => $q->whereHas('reel', fn ($r) => $r->where('competitor_account_id', $account->id)))
            ->orderBy('id');
    }

    public static function pendingCount(?CompetitorAccount $account = null): int
    {
        return self::pendingScripts($account)->count() + self::pendingLearning($account)->count();
    }

    /** A learning account whose reels are a week old: the next step scrapes it (Apify, no Gemini). */
    public static function staleAccount(): ?CompetitorAccount
    {
        if (! CompetitorSetting::current()->hasApify()) {
            return null;
        }

        return CompetitorAccount::query()->whereNotNull('learning_requested_at')
            ->where(fn ($q) => $q->whereNull('last_scraped_at')->orWhere('last_scraped_at', '<', now()->subDays(self::SCRAPE_EVERY_DAYS)))
            ->orderBy('last_scraped_at')->get()
            ->first(fn (CompetitorAccount $a) => ! Cache::has('competitor-scrape-tried-'.$a->id));
    }

    /** Notes learned since the last tidy-up. */
    public static function learnedSinceTidy(): int
    {
        return CompetitorBrainLog::query()->where('event', 'learned')->where('id', '>', (int) Cache::get(self::TIDIED, 0))->count();
    }

    public static function markTidied(): void
    {
        Cache::forever(self::TIDIED, (int) CompetitorBrainLog::query()->max('id'));
    }

    public static function busy(): bool
    {
        return Cache::has(self::LEASE);
    }

    /** From a page view: run the next step after the response, if nothing is running. */
    public static function nudge(): void
    {
        $work = self::staleAccount() !== null || (! self::paused() && self::pendingCount() > 0);
        if (! $work || ! Cache::add(self::LEASE, now()->toIso8601String(), now()->addMinutes(self::LEASE_MINUTES))) {
            return;
        }

        defer(function () {
            @set_time_limit(0);
            @ignore_user_abort(true);
            try {
                self::step();
            } finally {
                Cache::forget(self::LEASE);
            }
        });
    }

    /**
     * One step: learn from a waiting script, else script the next reel (and
     * learn from it straight away). Returns what it did, for the command.
     */
    public static function step(): ?string
    {
        if ($account = self::staleAccount()) {
            return self::scrape($account);
        }
        if (self::paused()) {
            return null;
        }
        if (self::learnedSinceTidy() >= self::TIDY_AFTER && CompetitorBrainNote::query()->active()->count() > 6) {
            return self::tidy();
        }

        if ($analysis = self::pendingLearning()->first()) {
            return self::learn($analysis);
        }

        $reel = self::pendingScripts()->with('account')->first();
        if (! $reel) {
            return null;
        }
        if (! ReelAnalysis::claim($reel)) {
            return 'skipped (busy) @'.$reel->account?->username;
        }

        try {
            $analysis = ReelAnalysis::run($reel);
        } catch (Throwable $e) {
            // Google's per-minute/day limit, or the monthly cap: not this reel's fault.
            // Leave it queued and stop for now; the next run picks it up.
            if (self::isLimit($e)) {
                $until = self::pause($e);
                CompetitorBrainLog::write('paused', self::plain($e->getMessage(), $until).' The reel stays in the queue.',
                    ['competitor_account_id' => $reel->competitor_account_id, 'competitor_reel_id' => $reel->id]);

                return 'paused (rate limit)';
            }
            CompetitorBrainLog::write('failed', 'Could not take the script of @'.$reel->account?->username.'\'s reel: '.self::plain($e->getMessage()),
                ['competitor_account_id' => $reel->competitor_account_id, 'competitor_reel_id' => $reel->id]);
            // Out of the queue until the next scrape gives it a fresh link.
            $reel->forceFill(['scraped_at' => now()->subDays(max(CompetitorReel::FRESH_DAYS, CompetitorReel::REFETCH_DAYS) + 1)])->save();
            if (! $e instanceof CompetitorAnalysisException) {
                report($e);
            }

            return 'script failed @'.$reel->account?->username.': '.$e->getMessage();
        } finally {
            ReelAnalysis::release($reel);
        }

        return 'scripted @'.$reel->account?->username.' ('.number_format((int) $reel->play_count).' views); '.self::learn($analysis);
    }

    /** A rate limit or spending cap: wait, don't drop. */
    public static function isLimit(Throwable $e): bool
    {
        return ($e instanceof CompetitorAnalysisException && in_array($e->status, [429, 503], true))
            || preg_match('/\b429\b|rate limit|quota|limit is used up|high demand|overloaded/i', $e->getMessage()) === 1;
    }

    public static function paused(): bool
    {
        return Cache::has(self::PAUSE);
    }

    /** When the pause ends (in the studio's time), or null when not paused. */
    public static function pausedUntil(): ?Carbon
    {
        $until = Cache::get(self::PAUSE);

        return is_string($until) ? Carbon::parse($until)->timezone('Asia/Kolkata') : null;
    }

    /**
     * Google's free tier allows so many calls a DAY per model; that resets at
     * midnight Pacific, so pausing ten minutes would only burn page views.
     */
    public static function isDailyLimit(Throwable|string $e): bool
    {
        return preg_match('/per ?day|PerDay|daily/i', is_string($e) ? $e : $e->getMessage()) === 1;
    }

    private static function pause(Throwable $e): Carbon
    {
        $until = self::isDailyLimit($e)
            ? now('America/Los_Angeles')->addDay()->startOfDay()->addMinutes(5)->utc()
            : now()->addMinutes(self::PAUSE_MINUTES);
        Cache::put(self::PAUSE, $until->toIso8601String(), $until);

        return $until;
    }

    /** An error as one readable sentence: no raw JSON from Google. */
    public static function plain(string $message, ?Carbon $until = null): string
    {
        if (self::isLimit(new \RuntimeException($message))) {
            $at = ($until ?? self::pausedUntil())?->timezone('Asia/Kolkata')->format('j M, g:i a');
            if (self::isDailyLimit($message)) {
                return "Google's free Gemini limit for today is used up. The brain carries on by itself".($at ? " after {$at}" : ' tomorrow').'.';
            }

            return 'Gemini is busy right now. The brain tries again in a few minutes.';
        }

        return Str::limit(trim(Str::before($message, ' Raw:')), 220);
    }

    /** Fetch a stale account's latest reels so there is something fresh to learn from. */
    private static function scrape(CompetitorAccount $account): string
    {
        Cache::put('competitor-scrape-tried-'.$account->id, true, now()->addHours(12));
        try {
            $result = (new CompetitorScraper(app()->bound(ApifyClient::class) ? app(ApifyClient::class) : ApifyClient::make()))->scrape($account);
        } catch (Throwable $e) {
            CompetitorBrainLog::write('failed', 'Could not fetch @'.$account->username.'\'s latest reels: '.self::plain($e->getMessage()), ['competitor_account_id' => $account->id]);
            if (! $e instanceof CompetitorAnalysisException) {
                report($e);
            }

            return 'scrape failed @'.$account->username;
        }
        CompetitorBrainLog::write('scraped', 'Fetched @'.$account->username.'\'s latest reels: '.$result['reels'].' reels, '.$result['newReels'].' new.', ['competitor_account_id' => $account->id]);

        return 'scraped @'.$account->username;
    }

    private static function tidy(): string
    {
        try {
            $merged = CompetitorBrain::tidy();
        } catch (Throwable $e) {
            if (self::isLimit($e)) {
                self::pause($e);

                return 'paused (rate limit)';
            }
            self::markTidied(); // don't retry on every page view
            CompetitorBrainLog::write('failed', 'Could not tidy the notes: '.self::plain($e->getMessage()));

            return 'tidy failed';
        }

        return "tidied ({$merged} merged)";
    }

    private static function learn(CompetitorReelAnalysis $analysis): string
    {
        try {
            $done = CompetitorBrain::learnFrom($analysis);

            return "learned {$done['learned']}, confirmed {$done['confirmed']}, contradicted {$done['contradicted']}";
        } catch (Throwable $e) {
            if (self::isLimit($e)) {
                self::pause($e);

                return 'paused (rate limit)';
            }
            CompetitorBrainLog::write('failed', 'Could not learn from a script: '.self::plain($e->getMessage()), ['competitor_reel_id' => $analysis->competitor_reel_id]);
            // Do not block the queue on one bad answer: mark it learned-with-nothing.
            $analysis->forceFill(['learned_at' => now()])->save();
            if (! $e instanceof CompetitorAnalysisException) {
                report($e);
            }

            return 'learning failed: '.$e->getMessage();
        }
    }
}
