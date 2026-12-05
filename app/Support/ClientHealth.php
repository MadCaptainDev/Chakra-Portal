<?php

namespace App\Support;

use App\Models\Client;
use App\Models\ClientHealthSnapshot;
use App\Models\ContentItem;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Shoot;
use App\Models\SocialAccount;
use App\Services\Instagram\InstagramReportData;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * One number per client, 0-100, that says "is this client OK?" -- built from
 * signals the portal already has, so a client drifting away shows up here
 * before they say so.
 *
 * Each signal scores 0..1 with a plain-English reason and a weight. A signal
 * with no data (no content target, no Instagram connected, never invoiced) is
 * left OUT and the rest re-weighted -- missing data is not bad news, and
 * counting it as zero would make every new client look like they are leaving.
 *
 * Uses money (payments), so only for User::canSeeMoney().
 */
final class ClientHealth
{
    public const HEALTHY = 75;

    public const WATCH = 50;

    /** Weights; they need not sum to 100 because skipped signals re-weight. */
    private const WEIGHTS = [
        'delivery' => 30,
        'payments' => 25,
        'reach' => 20,
        'pipeline' => 15,
        'shoots' => 10,
        'setup' => 10,
    ];

    public const LABELS = [
        'delivery' => 'Content delivered',
        'payments' => 'Payments',
        'reach' => 'Instagram views',
        'pipeline' => 'Videos in stock',
        'shoots' => 'Shoots',
        'setup' => 'Setup',
    ];

    /**
     * Every active client, worst first.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public static function all(): Collection
    {
        $lateness = self::paymentLateness();

        return Client::active()->orderBy('name')->get()
            ->map(fn (Client $client) => self::for($client, $lateness))
            ->sortBy(fn ($h) => [$h['score'] ?? 101, $h['client']->name])
            ->values();
    }

    /**
     * @param  array<int, array{avg: float, n: int}>|null  $lateness  pass when scoring many
     * @return array{client: Client, score: int|null, band: string, signals: array<string, array{score: float, weight: int, reason: string, tone: string}>, worst: string|null}
     */
    public static function for(Client $client, ?array $lateness = null): array
    {
        $lateness ??= self::paymentLateness($client->id);

        $signals = array_filter([
            'delivery' => self::delivery($client),
            'payments' => self::payments($client, $lateness[$client->id] ?? null),
            'reach' => self::reach($client),
            'pipeline' => self::pipeline($client),
            'shoots' => self::shoots($client),
            'setup' => $client->is_dm ? self::setup($client) : null,
        ]);

        foreach ($signals as $key => &$signal) {
            $signal['weight'] = self::WEIGHTS[$key];
            $signal['tone'] = self::tone($signal['score']);
        }
        unset($signal);

        $weight = array_sum(array_column($signals, 'weight'));
        $score = $weight > 0
            ? (int) round(array_sum(array_map(fn ($s) => $s['score'] * $s['weight'], $signals)) / $weight * 100)
            : null;

        // The one line to read: the weakest signal that is actually weak,
        // the heaviest one first when tied.
        $worst = collect($signals)->filter(fn ($s) => $s['score'] < 0.7)
            ->sortBy(fn ($s) => [$s['score'], -$s['weight']])->first();

        return [
            'client' => $client,
            'score' => $score,
            'band' => self::band($score),
            'signals' => $signals,
            'worst' => $worst['reason'] ?? null,
            // Two signals or fewer: shown, but marked, so 100 from "no
            // overdue invoices" alone is not read as a thriving client.
            'limited' => count($signals) <= 2,
        ];
    }

    public static function band(?int $score): string
    {
        return match (true) {
            $score === null => 'unknown',
            $score >= self::HEALTHY => 'healthy',
            $score >= self::WATCH => 'watch',
            default => 'risk',
        };
    }

    /**
     * Today's scores, written once a day the first time anyone looks -- the
     * scheduler cannot be relied on, and a trend needs history.
     *
     * @param  Collection<int, array<string, mixed>>  $healths
     * @return array<int, int> client_id => score 7+ days ago (closest snapshot)
     */
    public static function remember(Collection $healths): array
    {
        $today = today()->toDateString();

        foreach ($healths as $h) {
            if ($h['score'] === null) {
                continue;
            }
            ClientHealthSnapshot::query()->updateOrCreate(
                ['client_id' => $h['client']->id, 'taken_on' => $today],
                ['score' => $h['score'], 'signals' => collect($h['signals'])->map(fn ($s) => round($s['score'], 2))->all()],
            );
        }

        return ClientHealthSnapshot::query()
            ->where('taken_on', '<=', today()->subDays(7)->toDateString())
            ->where('taken_on', '>=', today()->subDays(35)->toDateString())
            ->orderBy('taken_on')
            ->get(['client_id', 'score'])
            ->pluck('score', 'client_id') // latest snapshot that is at least a week old wins
            ->map(fn ($s) => (int) $s)
            ->all();
    }

    // ——— Signals ——————————————————————————————————————————————

    /** Reels published in the last 30 days against the monthly target. */
    private static function delivery(Client $client): ?array
    {
        $ventures = $client->contentVentures();
        $target = (int) $client->contentAccounts()->get()->sum(fn ($a) => (int) $a->targetFor(ContentItem::SOURCE_REEL));
        if ($ventures === [] || $target <= 0) {
            return null;
        }

        $out = ContentItem::query()->visible()
            ->where('source', ContentItem::SOURCE_REEL)
            ->whereIn('venture', $ventures)
            ->whereIn('status', ContentDashboard::STATUS_GROUPS['published'])
            ->whereBetween('published_date', [today()->subDays(29)->startOfDay(), today()->endOfDay()])
            ->count();

        $ratio = min(1, $out / $target);

        return [
            'score' => $ratio,
            'reason' => $out >= $target
                ? "{$out} reels in the last 30 days — target {$target} met"
                : "{$out} of {$target} reels in the last 30 days",
        ];
    }

    /** Overdue invoices now, plus how late this client usually pays. */
    private static function payments(Client $client, ?array $history): ?array
    {
        $unpaid = $client->invoices()->where('status', Invoice::STATUS_UNPAID)->with('payments')->get();
        $everInvoiced = $unpaid->isNotEmpty() || $client->invoices()->exists();
        if (! $everInvoiced) {
            return null;
        }

        $overdue = $unpaid->filter(fn (Invoice $i) => $i->isOverdue() && $i->balanceDue() > 0);
        $oldest = $overdue->min('due_date');
        $days = $oldest ? (int) Carbon::parse($oldest)->diffInDays(today()) : 0;
        $owed = (float) $overdue->sum(fn (Invoice $i) => $i->balanceDue());

        $score = match (true) {
            $overdue->isEmpty() => 1.0,
            $days <= 7 => 0.8,
            $days <= 30 => 0.5,
            $days <= 60 => 0.25,
            default => 0.05,
        };

        // A habit of paying late takes a little off even with nothing overdue.
        $habit = $history && $history['n'] >= 3 && $history['avg'] > 10;
        if ($habit) {
            $score = max(0, $score - 0.15);
        }

        $reason = $overdue->isEmpty()
            ? 'Nothing overdue'
            : $overdue->count().' '.\Illuminate\Support\Str::plural('invoice', $overdue->count()).' overdue ('.ClientHub::rupees($owed).'), oldest '.$days.' '.\Illuminate\Support\Str::plural('day', $days);
        if ($habit) {
            $reason .= ' · usually pays ~'.(int) round($history['avg']).' days late';
        }

        return ['score' => $score, 'reason' => $reason];
    }

    /** Account-level Instagram views, last 30 days against the 30 before. */
    private static function reach(Client $client): ?array
    {
        $account = $client->socialAccounts()->forPlatform(SocialAccount::PLATFORM_INSTAGRAM)->first();
        // A token that stopped syncing is not a client losing views -- skip it.
        if (! $account || ! $account->last_synced_at || $account->last_synced_at->lt(now()->subDays(7))) {
            return null;
        }

        $now = InstagramReportData::overview($account, today()->subDays(29)->startOfDay(), today()->endOfDay())['views'];
        $before = InstagramReportData::overview($account, today()->subDays(59)->startOfDay(), today()->subDays(30)->endOfDay())['views'];

        if ($now === 0 && $before === 0) {
            return null;
        }
        if ($before === 0) {
            return ['score' => 1.0, 'reason' => number_format($now).' views in 30 days (new)'];
        }

        $change = ($now - $before) / $before;
        $score = match (true) {
            $change >= 0 => 1.0,
            $change >= -0.2 => 0.8,
            $change >= -0.4 => 0.5,
            $change >= -0.6 => 0.25,
            default => 0.1,
        };
        $pct = (int) round(abs($change) * 100);

        return [
            'score' => $score,
            'reason' => 'Views '.($change >= 0 ? "up {$pct}%" : "down {$pct}%").' vs the 30 days before ('.ClientReels::views($now).')',
        ];
    }

    /** Will videos run out before the next shoot? (ContentForecast) */
    private static function pipeline(Client $client): ?array
    {
        $f = ContentForecast::forClient($client);

        return match ($f['status']) {
            ContentForecast::STATUS_OK => ['score' => 1.0, 'reason' => $f['remaining'].' videos in stock'],
            ContentForecast::STATUS_WARNING => ['score' => 0.5, 'reason' => 'Videos run out '.($f['depletion_date']?->format('j M') ?? 'soon').' — book a shoot'],
            ContentForecast::STATUS_CRITICAL => ['score' => 0.1, 'reason' => 'Videos run out '.($f['depletion_date']?->format('j M') ?? 'within a week').' with no shoot booked'],
            default => null,
        };
    }

    /** Recent or upcoming shoots: a client nobody has filmed in two months is drifting. */
    private static function shoots(Client $client): ?array
    {
        $live = $client->shoots()->where('status', '!=', Shoot::STATUS_CANCELLED);
        if (! (clone $live)->exists()) {
            return null;
        }

        $next = (clone $live)->where('starts_at', '>=', now())->min('starts_at');
        if ($next) {
            return ['score' => 1.0, 'reason' => 'Next shoot '.Carbon::parse($next)->format('D j M')];
        }

        $last = Carbon::parse((clone $live)->where('starts_at', '<', now())->max('starts_at'));
        $days = (int) $last->diffInDays(today());

        return [
            'score' => match (true) {
                $days <= 21 => 1.0,
                $days <= 45 => 0.6,
                $days <= 60 => 0.3,
                default => 0.05,
            },
            'reason' => "Last shoot {$days} days ago, none booked",
        ];
    }

    private static function setup(Client $client): ?array
    {
        $p = ClientSetup::progress(ClientSetup::for($client));
        if ($p['total'] === 0) {
            return null;
        }

        return [
            'score' => $p['done'] / $p['total'],
            'reason' => $p['missing'] ? "{$p['missing']} setup ".\Illuminate\Support\Str::plural('item', $p['missing']).' still missing' : 'Setup complete',
        ];
    }

    // ——— Helpers ——————————————————————————————————————————————

    /** @return array<int, array{avg: float, n: int}> client_id => average days late */
    private static function paymentLateness(?int $clientId = null): array
    {
        return Payment::query()
            ->with('invoice:id,client_id,due_date')
            ->whereHas('invoice', fn ($q) => $q->whereNotNull('due_date')->when($clientId, fn ($q) => $q->where('client_id', $clientId)))
            ->get(['id', 'invoice_id', 'paid_on'])
            ->groupBy(fn (Payment $p) => $p->invoice->client_id)
            ->map(function (Collection $g) {
                $days = $g->map(fn (Payment $p) => $p->invoice->due_date->diffInDays($p->paid_on, false));

                return ['avg' => (float) $days->avg(), 'n' => $days->count()];
            })
            ->all();
    }

    private static function tone(float $score): string
    {
        return match (true) {
            $score >= 0.75 => 'good',
            $score >= 0.45 => 'warn',
            default => 'bad',
        };
    }
}
