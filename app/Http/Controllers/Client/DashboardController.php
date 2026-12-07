<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Client\Concerns\ResolvesClient;
use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\ContentItem;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Shoot;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The client's first screen: what they owe, what went out, what is coming.
 *
 * Five figures first, and nothing competes with them for attention -- a
 * client opens this to answer one of three questions and leave, and a page
 * that makes them read to find the balance has failed at the only thing it
 * is for. Team/AMC/announcements below are the deliberate exception: each
 * renders only when there is something real to say (a team actually
 * assigned, a SaaS product actually theirs, an announcement actually opted
 * in for clients -- see Announcement::scopeVisibleToClients()), so a client
 * with none of those never scrolls past an empty section, and the five
 * figures stay exactly what greets everyone else.
 */
class DashboardController extends Controller
{
    use ResolvesClient;

    public function index(Request $request): View
    {
        $client = $this->client($request);

        /*
         * Every tile on this page is a link into one of the sections the
         * studio decides per client (Client::PORTAL_SECTIONS), so a client
         * without a section must not be given the tile either -- it would
         * be a figure they cannot click through to, on the one screen
         * whose whole job is being clickable.
         *
         * Read here and used to skip the queries, not passed down for the
         * view to hide the result with: the money tiles are this client's
         * balance and their last payment, and a studio that has taken
         * Invoices off their portal has said they are not to be shown
         * their account. Computing it anyway would leave those figures one
         * stray @if away from the screen. Same reasoning as the credential
         * and competitor loads in ClientController::show().
         */
        $showBrief = $client->portalSectionEnabled('brief');
        $showInvoices = $client->portalSectionEnabled('invoices');
        $showWork = $client->portalSectionEnabled('work');
        $showShoots = $client->portalSectionEnabled('shoots');

        $invoices = $showInvoices
            ? $this->issuedInvoices($client)->with('payments')->get()
            : collect();

        $outstanding = $invoices->sum(fn (Invoice $invoice) => $invoice->balanceDue());
        $overdue = $invoices->filter(fn (Invoice $invoice) => $invoice->isOverdue());

        $lastPayment = $showInvoices
            ? Payment::whereIn('invoice_id', $invoices->pluck('id'))
                ->orderByDesc('paid_on')
                ->first()
            : null;

        return view('client.dashboard', [
            'client' => $client,
            'showBrief' => $showBrief,
            'showInvoices' => $showInvoices,
            'showWork' => $showWork,
            'showShoots' => $showShoots,

            /*
             * Null until the client has saved something. Loaded rather than
             * created: opening the dashboard must not start a brief on their
             * behalf, or "not started" stops meaning anything.
             */
            'brief' => $showBrief ? $client->brief()->with('answers')->first() : null,
            'outstanding' => $outstanding,
            'overdueCount' => $overdue->count(),
            'overdueAmount' => $overdue->sum(fn (Invoice $invoice) => $invoice->balanceDue()),
            'invoiceCount' => $invoices->count(),
            'lastPayment' => $lastPayment,
            'publishedThisMonth' => $showWork
                ? (clone $client)->contentItems()
                    ->whereDate('published_date', '>=', now()->startOfMonth()->toDateString())
                    ->whereDate('published_date', '<=', now()->endOfMonth()->toDateString())
                    ->count()
                : 0,
            'publishedTotal' => $showWork ? $client->contentItems()->count() : 0,
            'nextShoot' => $showShoots
                ? Shoot::where('client_id', $client->id)->upcoming()->ordered()->first()
                : null,
            'teamMembers' => $client->teamMembers()->get(),
            'saasProducts' => $client->saasProducts()->get(),
            'announcements' => Announcement::visibleToClients()->latest()->take(5)->get(),
        ]);
    }
}
