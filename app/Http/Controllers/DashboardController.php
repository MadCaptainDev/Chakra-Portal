<?php

namespace App\Http\Controllers;

use App\Models\Enquiry;
use App\Models\NotionShoot;
use App\Models\RoutineOccurrence;
use App\Models\Shoot;
use App\Models\Expense;
use App\Models\ExpensePayment;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\ExpenseLedger;
use App\Services\Notion\NotionSyncRunner;
use App\Support\ContentDashboard;
use App\Support\ContentForecast;
use App\Support\ContributionGraph;
use App\Support\DashboardLayout;
use App\Support\DashboardWidgets;
use App\Support\Metric;
use App\Support\PortfolioSuggestions;
use App\Support\TeamPulse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(private readonly ExpenseLedger $ledger) {}

    public function index(Request $request): View
    {
        // The cron is not firing, so the competitor brain moves on from page
        // views; the dashboard is the page that gets the most of them.
        \App\Services\Competitors\BrainQueue::nudge();

        $month = now()->startOfMonth();
        $monthKey = $month->format('Y-m');
        $monthEnd = $month->copy()->endOfMonth();

        // —— Invoices (this month by invoice_date) ——
        $monthInvoices = Invoice::query()
            ->with(['client', 'payments'])
            ->where('invoice_date', '>=', $month->toDateString())
            ->where('invoice_date', '<', $monthEnd->copy()->addDay()->toDateString())
            ->whereIn('status', [Invoice::STATUS_UNPAID, Invoice::STATUS_PAID])
            ->get();

        $invoiceDue = (float) $monthInvoices->sum('total');
        $invoicePaidAgainstMonth = (float) $monthInvoices->sum(
            fn (Invoice $invoice) => (float) $invoice->payments->sum('amount')
        );
        $invoiceOutstanding = max($invoiceDue - $invoicePaidAgainstMonth, 0);

        $thisMonthRevenue = (float) Payment::whereBetween('paid_on', [
            $month->copy()->startOfMonth(),
            $monthEnd,
        ])->sum('amount');

        $unpaidInvoices = Invoice::unpaid()->with(['client', 'payments'])->latest('due_date')->get();
        $outstanding = $unpaidInvoices->sum(fn (Invoice $invoice) => $invoice->balanceDue());
        $overdueInvoices = $unpaidInvoices->filter(fn (Invoice $invoice) => $invoice->isOverdue());
        $overdueCount = $overdueInvoices->count();
        $overdueAmount = $overdueInvoices->sum(fn (Invoice $invoice) => $invoice->balanceDue());
        $pendingApprovalCount = Invoice::pendingApproval()->count();
        $recentUnpaid = $unpaidInvoices->take(6);

        // —— Expenses (this month) ——
        $dueExpenses = Expense::dueIn($month);
        $expenseRows = $this->ledger->rowsFor($month, $dueExpenses);
        $expenseDue = (float) $expenseRows->sum('due');
        $expensePaid = (float) $expenseRows->sum('paid');
        $expenseOutstanding = max($expenseDue - $expensePaid, 0);

        $expenseByType = $expenseRows
            ->groupBy(fn ($row) => $row['expense']->type)
            ->map(fn ($group, $type) => [
                'type' => $type,
                'label' => Expense::TYPES[$type] ?? ucfirst((string) $type),
                'due' => (float) $group->sum('due'),
                'paid' => (float) $group->sum('paid'),
                'outstanding' => max((float) $group->sum('due') - (float) $group->sum('paid'), 0),
            ])
            ->values();

        $salaryRows = $expenseRows->filter(fn ($row) => $row['expense']->type === Expense::TYPE_SALARY);
        $salaryDue = (float) $salaryRows->sum('due');
        $salaryPaid = (float) $salaryRows->sum('paid');
        $salaryPending = max($salaryDue - $salaryPaid, 0);
        $salaryUnpaidCount = $salaryRows->filter(fn ($row) => $row['paid'] <= 0)->count();

        $emiRows = $expenseRows->filter(fn ($row) => $row['expense']->type === Expense::TYPE_EMI);
        $emiLoad = (float) $emiRows->sum('due');
        $emiPaid = (float) $emiRows->sum('paid');
        $emiUnpaidCount = $emiRows->filter(fn ($row) => $row['paid'] + 0.001 < $row['due'])->count();

        $billRows = $expenseRows->filter(fn ($row) => $row['expense']->type === Expense::TYPE_BILL);
        $billPending = max((float) $billRows->sum('due') - (float) $billRows->sum('paid'), 0);

        $otherRows = $expenseRows->filter(fn ($row) => $row['expense']->type === Expense::TYPE_OTHER);
        $otherSpent = (float) $otherRows->sum('due');

        $emiOpen = max($emiLoad - $emiPaid, 0);

        // —— Breakdowns: cashflow (6 months), expense mix, income mix, bottlenecks ——
        $monthlyCashflow = $this->monthlyCashflow(6);
        $expenseSplit = $this->expenseSplit($expenseByType);
        $income = $this->incomeSplitByClient($month, $monthEnd, $monthInvoices);
        $bottlenecks = $this->bottlenecks([
            'overdueAmount' => $overdueAmount,
            'invoiceOutstanding' => $invoiceOutstanding,
            'salaryPending' => $salaryPending,
            'emiOpen' => $emiOpen,
            'billPending' => $billPending,
            'otherSpent' => $otherSpent,
            'monthKey' => $monthKey,
        ]);

        $netCash = $thisMonthRevenue - $expensePaid;
        $burnCoverage = $expenseDue > 0
            ? round(($thisMonthRevenue / $expenseDue) * 100, 1)
            : null;

        /*
         * The studio is not only money. Enquiries, the team and the website
         * each get their own read here, and each can raise an action item --
         * an owner should not have to visit four screens to learn what is
         * waiting.
         */
        $employees = TeamPulse::employees();
        $teamHours = TeamPulse::hours($employees, $month);
        $teamBehind = TeamPulse::behind($employees);
        $pendingReviews = (int) $teamHours->sum('pending');

        /*
         * Only the count, and only so an unanswered lead can raise an action
         * item. Enquiries and the portfolio had a dashboard section each; both
         * are screens people go to on purpose, and repeating them here made a
         * page nobody read to the bottom of.
         */
        $unreadEnquiries = Enquiry::unread()->count();

        // Comment & Message Checker checks left open past their day.
        $missedRoutinesCount = RoutineOccurrence::overdueCount();

        // One candidate, not a section -- see PortfolioSuggestions::best()
        // for why a single link is the most this can ever offer.
        $portfolioSuggestion = PortfolioSuggestions::best();

        // Same list SendDepletionAlerts pushes over -- the dashboard is the
        // page someone opens without waiting for that push, so it should
        // not have to.
        $forecastCritical = ContentForecast::forAllClients()
            ->where('status', ContentForecast::STATUS_CRITICAL);

        // Same query SendMissingContentAlerts uses (see
        // Shoot::scopeNeedsContentAdded()), but scoped to this month here --
        // that command alerts once ever per shoot (content_missing_alert_
        // sent_at), which is right for a one-time nudge and wrong for a
        // glance widget: a shoot from eight months ago that nobody will
        // ever add a reel for now was inflating this count indefinitely
        // (63 all-time vs 2 this month, live). "Needs attention today"
        // means this month's shoots, not the studio's entire backlog.
        // ShootContentCheck also counts reels whose Notion "Shoot" field was
        // left empty, and the twin of a shoot booked twice.
        $missingContentCount = \App\Support\ShootContentCheck::missing(Shoot::query()->whereBetween('starts_at', [$month, $monthEnd]))->count();

        // Tomorrow's shoots that are not ready -- see ShootReadiness.
        $notReady = \App\Support\ShootReadiness::forDay(now()->addDay())->filter(fn (array $r) => $r['problems'] !== []);

        $actionItems = $this->actionItems([
            'notReady' => $notReady,
            'unreadEnquiries' => $unreadEnquiries,
            'missedRoutinesCount' => $missedRoutinesCount,
            'portfolioSuggestion' => $portfolioSuggestion,
            'forecastCriticalCount' => $forecastCritical->count(),
            'forecastCriticalNames' => $forecastCritical->take(2)
                ->map(fn (array $row) => $row['client']->name)
                ->implode(' and '),
            'missingContentCount' => $missingContentCount,
            'setupIncomplete' => \App\Support\ClientSetup::incompleteCount(),
            // Every active client needs someone running it.
            'noManager' => \App\Models\Client::query()->active()
                ->whereDoesntHave('teamMembers', fn ($q) => $q->where('client_team_members.is_account_manager', true))->count(),
            'pendingReviews' => $pendingReviews,
            'behindCount' => $teamBehind->count(),
            'behindNames' => $teamBehind->take(2)
                ->map(fn (array $row) => Str::before($row['employee']->name, ' '))
                ->implode(' and '),
            'pendingApprovalCount' => $pendingApprovalCount,
            'overdueCount' => $overdueCount,
            'overdueAmount' => $overdueAmount,
            'expenseOutstanding' => $expenseOutstanding,
            'salaryPending' => $salaryPending,
            'salaryUnpaidCount' => $salaryUnpaidCount,
            'emiUnpaidCount' => $emiUnpaidCount,
            'billPending' => $billPending,
            'invoiceOutstanding' => $invoiceOutstanding,
            'monthKey' => $monthKey,
            'netCash' => $netCash,
        ]);

        return view('dashboard', [
            // Twenty further figures used to be passed here, one per row of the
            // old bottlenecks widget. They are still computed above, because
            // bottlenecks() and actionItems() take them -- they are just no
            // longer handed to a view that stopped reading them.
            'month' => $month,
            'thisMonthRevenue' => $thisMonthRevenue,
            'outstanding' => $outstanding,
            'recentUnpaid' => $recentUnpaid,
            'expenseDue' => $expenseDue,
            'expensePaid' => $expensePaid,
            'netCash' => $netCash,
            'burnCoverage' => $burnCoverage,
            'monthlyCashflow' => $monthlyCashflow,
            'expenseSplit' => $expenseSplit,
            'incomeSplit' => $income['items'],
            'incomeMode' => $income['mode'],
            'bottlenecks' => $bottlenecks,
            'actionItems' => $actionItems,

            // Aliases for the outflow block. The figures above come from the
            // same month and the same ledger rows, so recomputing them here
            // would only risk the two disagreeing.
            'outflowDue' => $expenseDue,
            'outflowPaid' => $expensePaid,
            'outflowPending' => $expenseOutstanding,
            'emiThisMonth' => $emiLoad,

            // —— Team ——
            'teamHours' => $teamHours,
            'teamBehind' => $teamBehind,
            'teamMinutes' => (int) $teamHours->sum('minutes'),
            'pendingReviews' => $pendingReviews,
            'workGraph' => ContributionGraph::forTeam(),

            // —— Comment & Message Checker ——
            'missedRoutinesCount' => $missedRoutinesCount,

            // —— Delivery ——
            'content' => $this->contentPulse($month),
            'contentAccounts' => DashboardWidgets::contentAccounts(),
            'contentCards' => DashboardWidgets::contentCards($request->user(), $month),
            'pinnedAccountIds' => DashboardWidgets::pinnedAccountsFor($request->user())->pluck('id'),
            'hasPinnedAccounts' => DashboardWidgets::hasPinned($request->user()),

            // —— Layout ——
            // This person's own widget order and show/hide, resolved once
            // here rather than in the view -- see DashboardLayout's own
            // doc block for how a stale or partial saved preference is
            // reconciled against the real widget set.
            'dashboardWidgets' => DashboardLayout::resolveFor($request->user()),
        ]);
    }

    /**
     * Delivery, not money: how the month's content is tracking against
     * target, what is waiting to be shot, and what mapping is unfinished.
     *
     * The dashboard was entirely invoices, payroll and hours. A studio that
     * misses its content commitments still looks healthy on that page right
     * up to the moment a client asks why, so the thing the studio actually
     * sells now has a read here too.
     *
     * @return array<string, mixed>
     */
    private function contentPulse(Carbon $month): array
    {
        $board = ContentDashboard::forMonth($month);

        // upcomingShootsAll(5) is already limited to 5 rows for the list
        // below -- count()ing that same collection was quietly capping the
        // "Upcoming shoots" stat tile at 5 too, the moment there were more
        // than 5 (real bug: silently wrong the day a 6th one gets booked).
        // The real total is its own query.
        $upcoming = DashboardWidgets::upcomingShootsAll(5);
        $upcomingCount = Shoot::query()->upcoming()->count();

        /*
         * A deliberately simple heuristic, not a scheduling algorithm: the
         * studio has no stored idea of how long editing actually takes per
         * piece, so rather than pretend to compute one, every account
         * behind pace this month gets the same suggestion -- shoot with at
         * least EDIT_BUFFER_DAYS left before month end, so there is still
         * time to turn it around. Null once that date has already passed
         * (a month closing in three days with a five-day buffer has none
         * left to suggest) -- the view reads that as "as soon as possible"
         * rather than printing a date already in the past.
         */
        $editBufferDays = 5;
        $latestSafeShootDate = $month->copy()->endOfMonth()->subDays($editBufferDays);
        $suggestedShootBy = now()->greaterThan($latestSafeShootDate) ? null : $latestSafeShootDate;

        return [
            'types' => $board['typeTotals'],
            'total' => $board['grandTotal'],
            'target' => $board['grandTarget'],
            'previous' => $board['grandPrevious'],
            // Reel-specific, not the blended total-vs-target across all three
            // types: every video is a reel first (see ContentAccount::
            // TARGETABLE) -- Post/YouTube are supplementary, and an account
            // on-pace on posts while behind on reels was reading as "fine"
            // here before. Reel is the account's own real deliverable.
            'behind' => collect($board['clients'])
                ->flatMap(fn (array $group) => $group['rows'])
                ->filter(fn (array $row) => $row['types']['reel']['target'] !== null
                    && $row['types']['reel']['actual'] < $row['types']['reel']['target'])
                ->sortBy(fn (array $row) => $row['types']['reel']['pct'])
                ->take(5)
                ->map(fn (array $row) => $row + ['suggestedShootBy' => $suggestedShootBy])
                ->values(),
            'unmappedVentures' => $board['unmapped']->count(),
            'unmappedThisMonth' => $board['unmappedThisMonth'],
            'upcomingShoots' => $upcoming,
            'upcomingShootCount' => $upcomingCount,
            'shootsToImport' => NotionShoot::whereDoesntHave('shoot')->whereNotNull('shoot_date')->count(),
            'lastSynced' => NotionSyncRunner::lastSyncedAt(),
        ];
    }

    /**
     * Income vs outflow for the last N months (collections vs expense payments recorded).
     *
     * @return Collection<int, array{label: string, income: float, expense: float, net: float}>
     */
    private function monthlyCashflow(int $months): Collection
    {
        return collect(range($months - 1, 0))->map(function (int $monthsAgo) {
            $period = now()->subMonthsNoOverflow($monthsAgo)->startOfMonth();
            $end = $period->copy()->endOfMonth();

            $income = (float) Payment::whereBetween('paid_on', [$period, $end])->sum('amount');

            $expense = (float) ExpensePayment::whereDate('period', $period->toDateString())
                ->sum('amount_paid');

            return [
                'label' => $period->format('M'),
                'income' => $income,
                'expense' => $expense,
                'net' => $income - $expense,
            ];
        });
    }

    /**
     * Expense mix for the month, as bar-list rows.
     *
     * These used to be returned as three parallel arrays because Chart.js wanted
     * labels/values/colors as separate datasets. Nothing needs that shape now.
     *
     * @param  Collection<int, array<string, mixed>>  $expenseByType
     * @return list<array{label: string, value: float, color: string, href: string}>
     */
    private function expenseSplit(Collection $expenseByType): array
    {
        $colors = [
            Expense::TYPE_EMI => '#0f766e',
            Expense::TYPE_SALARY => '#16a34a',
            Expense::TYPE_BILL => '#0284c7',
            Expense::TYPE_OTHER => '#ca8a04',
        ];

        $routes = [
            Expense::TYPE_EMI => 'emi.index',
            Expense::TYPE_SALARY => 'salaries.index',
            Expense::TYPE_BILL => 'bills.index',
            Expense::TYPE_OTHER => 'other.index',
        ];

        return collect([Expense::TYPE_EMI, Expense::TYPE_SALARY, Expense::TYPE_BILL, Expense::TYPE_OTHER])
            ->map(function (string $type) use ($expenseByType, $colors, $routes) {
                $row = $expenseByType->firstWhere('type', $type);
                $paid = (float) ($row['paid'] ?? 0);
                $due = (float) ($row['due'] ?? 0);

                return [
                    'label' => Expense::TYPES[$type] ?? ucfirst($type),
                    'value' => $due,
                    'color' => $colors[$type] ?? '#6b7280',
                    'href' => route($routes[$type]),
                    'hint' => $due > 0 ? number_format($paid, 0).' paid so far' : null,
                ];
            })
            ->filter(fn (array $row) => $row['value'] > 0)
            ->values()
            ->all();
    }

    /**
     * Income mix: prefer collections this month by client; fall back to invoiced totals.
     *
     * @param  Collection<int, Invoice>  $monthInvoices
     * @return array{items: list<array{label: string, value: float, color: string}>, mode: string}
     */
    private function incomeSplitByClient(Carbon $month, Carbon $monthEnd, Collection $monthInvoices): array
    {
        $palette = ['#0f766e', '#ca8a04', '#0284c7', '#dc2626', '#7c3aed', '#ea580c', '#64748b'];

        $collected = Payment::query()
            ->whereBetween('paid_on', [$month, $monthEnd])
            ->with('invoice.client')
            ->get()
            ->groupBy(fn (Payment $payment) => $payment->invoice?->client?->name ?: 'Unknown')
            ->map(fn (Collection $group, string $name) => [
                'label' => $name,
                'value' => (float) $group->sum('amount'),
            ])
            ->sortByDesc('value')
            ->values();

        $mode = 'collected';

        if ($collected->sum('value') <= 0) {
            $mode = 'invoiced';
            $collected = $monthInvoices
                ->groupBy(fn (Invoice $invoice) => $invoice->client?->name ?: 'Unknown')
                ->map(fn (Collection $group, string $name) => [
                    'label' => $name,
                    'value' => (float) $group->sum('total'),
                ])
                ->sortByDesc('value')
                ->values();
        }

        // Top 5 + Other
        if ($collected->count() > 5) {
            $top = $collected->take(5);
            $other = (float) $collected->slice(5)->sum('value');
            $collected = $top->values();
            if ($other > 0) {
                $collected->push(['label' => 'Other', 'value' => $other]);
            }
        }

        return [
            'items' => $collected->values()->map(fn (array $row, int $i) => [
                'label' => $row['label'],
                'value' => $row['value'],
                'color' => $palette[$i % count($palette)],
            ])->all(),
            'mode' => $mode,
        ];
    }

    /**
     * Pressure points that block cashflow — amounts still open.
     *
     * Each row carries the link to the screen that clears it, so the block is
     * a work queue rather than a picture of one.
     *
     * @param  array<string, mixed>  $ctx
     * @return list<array{label: string, value: float, color: string, href: string}>
     */
    private function bottlenecks(array $ctx): array
    {
        $monthKey = $ctx['monthKey'];

        return collect([
            ['label' => 'Overdue invoices', 'value' => (float) $ctx['overdueAmount'], 'color' => '#dc2626', 'href' => route('invoices.index', ['status' => 'unpaid'])],
            ['label' => 'Month invoices open', 'value' => (float) $ctx['invoiceOutstanding'], 'color' => '#ca8a04', 'href' => route('invoices.index', ['month' => $monthKey])],
            ['label' => 'Payroll pending', 'value' => (float) $ctx['salaryPending'], 'color' => '#16a34a', 'href' => route('salaries.index', ['month' => $monthKey])],
            ['label' => 'EMI open', 'value' => (float) $ctx['emiOpen'], 'color' => '#0f766e', 'href' => route('emi.index', ['month' => $monthKey])],
            ['label' => 'Bills pending', 'value' => (float) $ctx['billPending'], 'color' => '#0284c7', 'href' => route('bills.index', ['month' => $monthKey])],
            ['label' => 'One-time spent', 'value' => (float) $ctx['otherSpent'], 'color' => '#64748b', 'href' => route('other.index', ['month' => $monthKey])],
        ])->filter(fn (array $row) => $row['value'] > 0)->values()->all();
    }

    /**
     * Prioritized work list for the company this month.
     *
     * @param  array<string, mixed>  $ctx
     * @return list<array{tone: string, title: string, detail: string, href: string, cta: string}>
     */
    private function actionItems(array $ctx): array
    {
        $items = [];

        /*
         * Enquiries lead. A lead going cold costs more than an unapproved
         * invoice sitting a day longer, and unlike everything below it there
         * is a person on the other end waiting to hear back.
         */
        if ($ctx['unreadEnquiries'] > 0) {
            $items[] = [
                'tone' => 'red',
                'domain' => 'Enquiries',
                'title' => $ctx['unreadEnquiries'].' '.Str::plural('enquiry', $ctx['unreadEnquiries']).' unread',
                'detail' => 'Nobody has opened these yet. Leads go cold fast.',
                'href' => route('enquiries.index'),
                'cta' => 'Open',
            ];
        }

        /*
         * Same urgency tier as enquiries: a client running out of content
         * with nothing booked is a relationship problem the moment they
         * notice, not a metric to catch up on later. See ContentForecast.
         */
        if (($ctx['forecastCriticalCount'] ?? 0) > 0) {
            $items[] = [
                'tone' => 'red',
                'domain' => 'Content',
                'title' => $ctx['forecastCriticalCount'].' '.Str::plural('client', $ctx['forecastCriticalCount']).' running out of content',
                'detail' => $ctx['forecastCriticalNames'] !== ''
                    ? $ctx['forecastCriticalNames'].' — depleting soon with no shoot booked before then.'
                    : 'Depleting soon with no shoot booked before then.',
                'href' => route('forecast.index'),
                'cta' => 'Book shoots',
            ];
        }

        /*
         * Footage exists but nobody's told the content pipeline yet -- the
         * gap between "shot it" and "it's trackable". See Shoot::
         * scopeNeedsContentAdded().
         */
        // DM clients missing mandatory setup (Google Business Profile, Meta ad
        // account, ...) -- see App\Support\ClientSetup.
        if (($ctx['noManager'] ?? 0) > 0) {
            $items[] = [
                'tone' => 'red',
                'domain' => 'Clients',
                'title' => $ctx['noManager'].' active '.Str::plural('client', $ctx['noManager']).' with no account manager',
                'detail' => 'Nobody is assigned to run them, so their To-dos have no owner.',
                'href' => route('clients.index', ['status' => 'unassigned']),
                'cta' => 'Assign',
            ];
        }

        if (($ctx['setupIncomplete'] ?? 0) > 0) {
            $items[] = [
                'tone' => 'amber',
                'domain' => 'Clients',
                'title' => $ctx['setupIncomplete'].' DM '.Str::plural('client', $ctx['setupIncomplete']).' missing mandatory setup',
                'detail' => 'Google Business Profile, Meta ad account, social accounts, brand and paperwork.',
                'href' => route('client-setup.index'),
                'cta' => 'Review',
            ];
        }

        if (($ctx['missingContentCount'] ?? 0) > 0) {
            $items[] = [
                'tone' => 'amber',
                'domain' => 'Content',
                'title' => $ctx['missingContentCount'].' completed '.Str::plural('shoot', $ctx['missingContentCount']).' not in the Reel Planner yet',
                'detail' => 'Footage was shot, but nothing has been added to Notion\'s content pipeline for it.',
                'href' => route('shoots.index', ['past' => 1, 'status' => 'completed']),
                'cta' => 'Review',
            ];
        }

        if (($ctx['notReady'] ?? collect())->isNotEmpty()) {
            $first = $ctx['notReady']->first();
            $items[] = [
                'tone' => collect($first['problems'])->contains('tone', 'red') ? 'red' : 'amber',
                'domain' => 'Shoots',
                'title' => $ctx['notReady']->count().' of tomorrow\'s '.Str::plural('shoot', $ctx['notReady']->count()).' not ready',
                'detail' => trim($first['shoot']->title).': '.collect($first['problems'])->pluck('label')->implode(', ')
                    .($ctx['notReady']->count() > 1 ? ' — and '.($ctx['notReady']->count() - 1).' more.' : '.'),
                'href' => $ctx['notReady']->count() === 1 ? route('shoots.show', $first['shoot']) : route('shoots.calendar'),
                'cta' => 'Fix',
            ];
        }

        if (($ctx['missedRoutinesCount'] ?? 0) > 0) {
            $items[] = [
                'tone' => 'amber',
                'domain' => 'Instagram',
                'title' => $ctx['missedRoutinesCount'].' DM / comment '.Str::plural('check', $ctx['missedRoutinesCount']).' missed',
                'detail' => 'Accounts in the Comment & Message Checker nobody ticked on their day.',
                'href' => route('inbox-desk.index'),
                'cta' => 'Open checker',
            ];
        }

        /*
         * A post/reel already outperforming the studio's own portfolio
         * average that nobody has added yet -- a positive opportunity, not
         * a problem, so it gets the neutral brand tone rather than amber/red.
         */
        if ($ctx['portfolioSuggestion']) {
            $suggestion = $ctx['portfolioSuggestion'];
            $media = $suggestion['media'];

            $items[] = [
                'tone' => 'brand',
                'domain' => 'Portfolio',
                'title' => 'A '.strtolower($media->typeLabel()).' is outperforming your portfolio and isn\'t added',
                'detail' => Metric::count($suggestion['value']).' '.$suggestion['metric']
                    .' — '.($media->shortCaption(70)).', '.($media->posted_at?->format('j M Y') ?? 'date unknown')
                    .'. The portfolio\'s own average is '.Metric::count($suggestion['bar']).'.',
                'href' => route('portfolio.create', ['client_id' => $suggestion['clientId'], 'media_id' => $media->id]),
                'cta' => 'Add it',
            ];
        }

        if ($ctx['pendingApprovalCount'] > 0) {
            $items[] = [
                'tone' => 'amber',
                'domain' => 'Money',
                'title' => $ctx['pendingApprovalCount'].' invoice(s) need approval',
                'detail' => 'These are waiting for your approval — nothing goes out until then.',
                'href' => route('invoices.index', ['status' => 'pending_approval']),
                'cta' => 'Review',
            ];
        }

        if ($ctx['overdueCount'] > 0) {
            $items[] = [
                'tone' => 'red',
                'domain' => 'Money',
                'title' => $ctx['overdueCount'].' overdue invoice(s)',
                'detail' => number_format($ctx['overdueAmount'], 2).' waiting to be collected.',
                'href' => route('invoices.index', ['status' => 'unpaid']),
                'cta' => 'Chase',
            ];
        }

        if ($ctx['salaryPending'] > 0) {
            $items[] = [
                'tone' => 'amber',
                'domain' => 'Money',
                'title' => 'Payroll incomplete',
                'detail' => number_format($ctx['salaryPending'], 2).' pending across '.$ctx['salaryUnpaidCount'].' staff.',
                'href' => route('salaries.index', ['month' => $ctx['monthKey']]),
                'cta' => 'Pay staff',
            ];
        }

        if ($ctx['emiUnpaidCount'] > 0) {
            $items[] = [
                'tone' => 'red',
                'domain' => 'Money',
                'title' => $ctx['emiUnpaidCount'].' EMI payment(s) open',
                'detail' => 'Keep finance schedules current to avoid penalties.',
                'href' => route('emi.index', ['month' => $ctx['monthKey']]),
                'cta' => 'Pay EMI',
            ];
        }

        if ($ctx['billPending'] > 0) {
            $items[] = [
                'tone' => 'amber',
                'domain' => 'Money',
                'title' => 'Bills still open',
                'detail' => number_format($ctx['billPending'], 2).' budgeted but not fully paid.',
                'href' => route('bills.index', ['month' => $ctx['monthKey']]),
                'cta' => 'Pay bills',
            ];
        }

        if ($ctx['invoiceOutstanding'] > 0 && $ctx['overdueCount'] === 0) {
            $items[] = [
                'tone' => 'brand',
                'domain' => 'Money',
                'title' => 'Month invoice balance open',
                'detail' => number_format($ctx['invoiceOutstanding'], 2).' of this month’s invoices not yet collected.',
                'href' => route('invoices.index', ['month' => $ctx['monthKey']]),
                'cta' => 'Follow up',
            ];
        }

        if ($ctx['pendingReviews'] > 0) {
            $items[] = [
                'tone' => 'amber',
                'domain' => 'Team',
                'title' => $ctx['pendingReviews'].' timesheet '.Str::plural('day', $ctx['pendingReviews']).' undecided',
                'detail' => 'Accept them or send them back with a reason — nobody knows their hours are accepted until you do.',
                'href' => route('timesheets.index'),
                'cta' => 'Review',
            ];
        }

        if ($ctx['behindCount'] > 0) {
            $items[] = [
                'tone' => 'amber',
                'domain' => 'Team',
                'title' => $ctx['behindCount'].' logged nothing this week',
                'detail' => $ctx['behindNames'] !== ''
                    ? $ctx['behindNames'].' '.($ctx['behindCount'] === 1 ? 'has' : 'have').' been quiet since Monday.'
                    : 'Nobody has logged hours since Monday.',
                'href' => route('timesheets.index'),
                'cta' => 'Chase',
            ];
        }

        if ($ctx['netCash'] < 0) {
            $items[] = [
                'tone' => 'red',
                'domain' => 'Money',
                'title' => 'Cash outflow ahead of collections',
                'detail' => 'This month paid out '.number_format(abs($ctx['netCash']), 2).' more than collected. Prioritize receivables.',
                'href' => route('invoices.index', ['status' => 'unpaid']),
                'cta' => 'Collections',
            ];
        }

        if ($items === []) {
            $items[] = [
                'tone' => 'green',
                'domain' => 'Money',
                'title' => 'Nothing urgent right now',
                'detail' => 'Payroll, EMIs, bills and approvals look under control for this month.',
                'href' => route('expenses.index', ['month' => $ctx['monthKey']]),
                'cta' => 'Overview',
            ];
        }

        return $items;
    }
}
