<?php

use App\Http\Controllers\AiSettingController;
use App\Http\Controllers\AnnouncementController;
use App\Http\Controllers\BillController;
use App\Http\Controllers\BriefQuestionController;
use App\Http\Controllers\BrowserSessionController;
use App\Http\Controllers\CallSheetController;
use App\Http\Controllers\Client\BriefController as ClientBriefController;
use App\Http\Controllers\Client\ContentCalendarController as ClientContentCalendarController;
use App\Http\Controllers\Client\DashboardController as ClientDashboardController;
use App\Http\Controllers\Client\InstagramConnectionController as ClientInstagramConnectionController;
use App\Http\Controllers\Client\InstagramInsightsController as ClientInstagramInsightsController;
use App\Http\Controllers\Client\InvoiceController as ClientInvoiceController;
use App\Http\Controllers\Client\MonthlyReportController as ClientMonthlyReportController;
use App\Http\Controllers\Client\PortfolioController as ClientPortfolioController;
use App\Http\Controllers\Client\ProposalController as ClientProposalController;
use App\Http\Controllers\Client\ScriptApprovalController as ClientScriptApprovalController;
use App\Http\Controllers\Client\ShootController as ClientShootController;
use App\Http\Controllers\Client\ShootRequestController as ClientShootRequestController;
use App\Http\Controllers\Client\SocialController as ClientSocialController;
use App\Http\Controllers\Client\WorkController as ClientWorkController;
use App\Http\Controllers\ClientAdvanceController;
use App\Http\Controllers\ClientBriefLinkController;
use App\Http\Controllers\ClientScriptApprovalLinkController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\ClientCredentialController;
use App\Http\Controllers\ClientLoginController;
use App\Http\Controllers\ClientTeamMemberController;
use App\Http\Controllers\CompetitorAccountController;
use App\Http\Controllers\CompetitorSettingController;
use App\Http\Controllers\ContentAccountController;
use App\Http\Controllers\ContentDashboardController;
use App\Http\Controllers\ContentItemAssignmentController;
use App\Http\Controllers\EditorUpdatesController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DashboardLayoutController;
use App\Http\Controllers\DashboardWidgetController;
use App\Http\Controllers\DeliveryController;
use App\Http\Controllers\DeveloperController;
use App\Http\Controllers\EditorOutputController;
use App\Http\Controllers\EmiController;
use App\Http\Controllers\EnquiryController;
use App\Http\Controllers\EquipmentController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\ForecastController;
use App\Http\Controllers\GoogleKeepImportController;
use App\Http\Controllers\InboxDeskController;
use App\Http\Controllers\InboxDeskSetupController;
use App\Http\Controllers\InsightsController;
use App\Http\Controllers\InstagramConnectionController;
use App\Http\Controllers\InstagramInsightsController;
use App\Http\Controllers\InstagramSettingController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\InvoiceTemplateController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\McpOAuthController;
use App\Http\Controllers\McpTokenController;
use App\Http\Controllers\MonthlyReportController;
use App\Http\Controllers\My\CalendarController as MyCalendarController;
use App\Http\Controllers\My\DashboardController as MyDashboardController;
use App\Http\Controllers\My\SalaryController as MySalaryController;
use App\Http\Controllers\My\ShootRunController;
use App\Http\Controllers\LiveScriptController;
use App\Http\Controllers\My\TeamController as MyTeamController;
use App\Http\Controllers\My\TimesheetController as MyTimesheetController;
use App\Http\Controllers\My\EditingController as MyEditingController;
use App\Http\Controllers\My\TodoController as MyTodoController;
use App\Http\Controllers\NotificationCenterController;
use App\Http\Controllers\NotionSettingController;
use App\Http\Controllers\NotionShootController;
use App\Http\Controllers\OtherExpenseController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PortfolioCategoryController;
use App\Http\Controllers\PortfolioItemController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProposalCommentController;
use App\Http\Controllers\ProposalController;
use App\Http\Controllers\PublicAdReportController;
use App\Http\Controllers\PublicBriefController;
use App\Http\Controllers\PublicInvoiceController;
use App\Http\Controllers\PublicMonthlyReportController;
use App\Http\Controllers\PublicPortfolioController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\PublicProposalController;
use App\Http\Controllers\PublicScriptApprovalController;
use App\Http\Controllers\PublicQuotationController;
use App\Http\Controllers\PushSettingController;
use App\Http\Controllers\PushTokenController;
use App\Http\Controllers\QuotationController;
use App\Http\Controllers\RecurringInvoiceController;
use App\Http\Controllers\SaasProductController;
use App\Http\Controllers\SalaryController;
use App\Http\Controllers\ScriptCommentController;
use App\Http\Controllers\ScriptController;
use App\Http\Controllers\ScriptSectionController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\ShootCalendarController;
use App\Http\Controllers\ShootController;
use App\Http\Controllers\ShootCrewController;
use App\Http\Controllers\ShootKitController;
use App\Http\Controllers\StudioMapActionController;
use App\Http\Controllers\StudioMapController;
use App\Http\Controllers\TaxonomyTermController;
use App\Http\Controllers\TimesheetAdminController;
use App\Http\Controllers\TimesheetDayController;
use App\Http\Controllers\TodoReviewController;
use App\Http\Controllers\TodoTrackerController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\WhatsappActivityController;
use App\Http\Controllers\WhatsappCampaignController;
use App\Http\Controllers\WhatsappContactController;
use App\Http\Controllers\WhatsappConversationNoteController;
use App\Http\Controllers\WhatsappCrmDashboardController;
use App\Http\Controllers\WhatsappFlowController;
use App\Http\Controllers\WhatsappFlowSessionController;
use App\Http\Controllers\WhatsappInboxController;
use App\Http\Controllers\WhatsappPhonebookController;
use App\Http\Controllers\WhatsappQuickReplyController;
use App\Http\Controllers\WhatsappSettingController;
use App\Http\Controllers\WhatsappTemplateController;
use App\Http\Controllers\WorkloadController;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;

// Public landing page. Signed-in users go to whichever home their role has.
Route::get('/', LandingController::class)->name('home');

// Public portfolio screen. Kept off the /portfolio-items admin path so the two
// can never shadow each other.
Route::get('/portfolio', [PublicPortfolioController::class, 'index'])->name('portfolio');
Route::get('/t/hit', [\App\Http\Controllers\SiteTrackController::class, 'hit'])->middleware('throttle:120,1')->name('site.hit');
Route::get('/t/event', [\App\Http\Controllers\SiteTrackController::class, 'event'])->middleware('throttle:240,1')->name('site.event');
Route::get('/portfolio/live', [PublicPortfolioController::class, 'live'])->middleware('throttle:60,1')->name('portfolio.live');
Route::get('/portfolio/{portfolioItem}/play', [PublicPortfolioController::class, 'play'])->middleware('throttle:60,1')->name('portfolio.play');

// The case study for one piece. Named portfolio.detail rather than
// portfolio.show because the portfolio.* names belong to the admin CRUD.
Route::get('/portfolio/{portfolioItem}', [PublicPortfolioController::class, 'show'])->name('portfolio.detail');

// Every public page for search engines -- see public/robots.txt.
Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');

// Privacy policy. Public and outside every auth group on purpose: Meta, Google
// and the app stores fetch this URL as an anonymous stranger, and a policy
// behind a login is a policy they fail the app for.
Route::get('/team', \App\Http\Controllers\TeamPageController::class)->name('team');
Route::view('/privacy', 'privacy')->name('privacy');

// Terms of service. Public for the same reason, and asked for by Meta in the
// same breath as the privacy policy.
Route::view('/terms', 'terms')->name('terms');

/*
 * The brand brief on a one-time link, for the many clients who have no login.
 *
 * Unauthenticated by necessity and by design: the token in the path is the
 * only credential, so there is no {client} to tamper with and a wrong token is
 * a 404. Throttled because it is a public write -- generously, because a
 * client saving a long form repeatedly is the expected behaviour, not abuse.
 */
Route::middleware('throttle:30,1')->group(function () {
    Route::get('brief/{token}', [PublicBriefController::class, 'show'])->name('brief.public');

    /*
     * withoutMiddleware(ValidateCsrfToken) on these two route objects
     * directly, not a global except() URI pattern in bootstrap/app.php --
     * the logged-in client portal's own brief routes live under client/brief
     * (see the "client." group further down) so a pattern scoped to this
     * prefix would not actually collide with them, but a route-level
     * exemption needs no such reasoning about paths at all: it is tied to
     * the exact route object, so it is correct by construction regardless of
     * what either URI looks like today or is renamed to later.
     *
     * The exemption itself is deliberate, not an oversight: the long random
     * token in the path IS this route's real credential, and it cannot be
     * embedded in a forged cross-site form by anyone who does not already
     * have it -- at which point they already have full access regardless of
     * CSRF. Session-based CSRF protects ambient cookie authority, and there
     * is no ambient authority here to protect. What it was actually doing
     * was silently breaking a long brief-filling session: the wizard
     * autosaves via fetch() every ~900ms of typing, and once the PHP session
     * (SESSION_LIFETIME=120 minutes) expired mid-fill, both autosave and the
     * final submit started failing with 419 -- and fetch() does not treat an
     * HTTP error status as a failure, so the autosave failures were
     * completely silent (see the JS's own saveNow(), which only checks
     * res.ok). A real client (Thillai Pets Clinic) filled out a full brief
     * that was never saved anywhere, client-side or server-side, because of
     * exactly this.
     */
    Route::withoutMiddleware(ValidateCsrfToken::class)->group(function () {
        Route::post('brief/{token}', [PublicBriefController::class, 'update'])->name('brief.public.update');
        Route::post('brief/{token}/submit', [PublicBriefController::class, 'submit'])->name('brief.public.submit');
    });

    /*
     * A proposal on a no-login link: the client reads it, comments on any
     * section, and downloads the PDF. Same token-is-the-credential rule as
     * brief/{token}; unknown or revoked is a 404. The comment POST is
     * CSRF-exempt for the same reason as the brief's -- somebody reading a
     * 22-page proposal can easily outlast the session, and a 419 would throw
     * their comment away.
     */
    Route::get('p/{token}', [PublicProposalController::class, 'show'])->name('proposals.public');
    Route::get('p/{token}/pdf', [PublicProposalController::class, 'pdf'])->name('proposals.public-pdf');
    Route::post('p/{token}/comments', [PublicProposalController::class, 'comment'])
        ->withoutMiddleware(ValidateCsrfToken::class)
        ->name('proposals.public.comment');

    /*
     * A client's script approval queue on a no-login link -- same rule as
     * brief/{token} and p/{token}: the token in the path is the only
     * credential, so there is no {client} to tamper with and a wrong token is
     * a 404. CSRF-exempt for the write actions for the same reason as the
     * brief's autosave and the proposal's comment box: the session this
     * request arrives with may be long gone by the time somebody actually
     * taps Approve.
     *
     * URI is "review", not "scripts/approve" -- see the comment on the
     * writing/ group above about Hostinger's edge WAF 403ing every path
     * under /scripts/.
     */
    Route::get('review/{token}', [PublicScriptApprovalController::class, 'index'])->name('client.scripts.public');
    Route::get('review/{token}/{script}', [PublicScriptApprovalController::class, 'show'])->name('client.scripts.public.show');
    Route::withoutMiddleware(ValidateCsrfToken::class)->group(function () {
        Route::post('review/{token}/{script}/approve', [PublicScriptApprovalController::class, 'approve'])->name('client.scripts.public.approve');
        Route::post('review/{token}/{script}/request-changes', [PublicScriptApprovalController::class, 'requestChanges'])->name('client.scripts.public.request-changes');
        Route::post('review/{token}/{script}/comment', [PublicScriptApprovalController::class, 'comment'])->name('client.scripts.public.comment');
        Route::post('review/{token}/{script}/highlights', [PublicScriptApprovalController::class, 'highlight'])->middleware('throttle:60,1')->name('client.scripts.public.highlights');
    });

    /*
     * One script on a no-login live link for the shoot: read and edit, every
     * phone holding it kept in step by polling. Token-is-the-credential, as
     * above; writes CSRF-exempt and throttled. "set/", not "scripts/", for the
     * WAF reason on the writing/ group.
     */
    Route::get('set/{token}', [LiveScriptController::class, 'show'])->name('scripts.live');
    Route::get('set/{token}/state', [LiveScriptController::class, 'poll'])->middleware('throttle:120,1')->name('scripts.live.state');
    Route::withoutMiddleware(ValidateCsrfToken::class)->middleware('throttle:90,1')->group(function () {
        Route::patch('set/{token}/sections/{section}', [LiveScriptController::class, 'update'])->whereNumber('section')->name('scripts.live.update');
        Route::post('set/{token}/sections', [LiveScriptController::class, 'store'])->name('scripts.live.store');
    });
});

// Free reel audit: the lead form on the public site, its report, and the report's poll.
Route::get('/free-audit', [\App\Http\Controllers\FreeAuditController::class, 'create'])->name('audit.create');
Route::post('/free-audit', [\App\Http\Controllers\FreeAuditController::class, 'store'])->middleware('throttle:3,10')->name('audit.store');
Route::get('/free-audit/{audit}', [\App\Http\Controllers\FreeAuditController::class, 'show'])->name('audit.show');
Route::get('/free-audit/{audit}/story.jpg', [\App\Http\Controllers\FreeAuditController::class, 'story'])->middleware('throttle:30,1')->name('audit.story');
Route::get('/free-audit/{audit}/status', [\App\Http\Controllers\FreeAuditController::class, 'status'])->middleware('throttle:60,1')->name('audit.status');

// Public enquiry form. Throttled because it is unauthenticated and sends mail.
Route::post('/enquiry', [EnquiryController::class, 'store'])
    ->middleware('throttle:5,1')
    ->name('enquiry.store');

/*
 * An invoice PDF a client can open without an account -- the link sent over
 * WhatsApp when an invoice is approved (see InvoiceController::sendWhatsapp()).
 * Token-only, same convention as brief/{token} above: Meta's own
 * template-button rules require a static base URL plus exactly one path
 * segment ("https://.../i/{{1}}"), which rules out a signed route's query
 * string, so the token itself -- not a signature -- is the credential.
 */
Route::get('i/{token}', [PublicInvoiceController::class, 'pdf'])->name('invoices.public-pdf');

// Same convention as i/{token} above, for the "Send via WhatsApp" link on a
// quotation's show page (see QuotationController::sendWhatsapp()).
Route::get('q/{token}', [PublicQuotationController::class, 'pdf'])->name('quotations.public-pdf');

// Same convention, for a monthly Instagram report sent as a link -- the way
// it reaches someone outside WhatsApp's 24-hour window (see
// MonthlyReportController::sendWhatsapp()).
Route::get('r/{token}', [PublicMonthlyReportController::class, 'pdf'])->name('reports.public-pdf');

/*
 * A month of paid-ads results (Meta Ads and the like) on a no-login link --
 * see AdReport and the ad-reports:import command. Token-only, same as i/ and
 * q/ above. Deliberately not "ads/{token}": ad blockers hide any address
 * containing /ads/, and a client with one installed would see a blank page.
 */
Route::get('results/{token}', [PublicAdReportController::class, 'show'])->name('ad-reports.public');

/*
 * Shared account area — admins and employees both manage their own profile.
 */
Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');

    // The top-bar bell's feed -- see NotificationCenterController for why
    // this needs no migration.
    Route::get('/notification-center/feed', [NotificationCenterController::class, 'feed'])
        ->name('notification-center.feed');
    Route::post('/notification-center/read', [NotificationCenterController::class, 'markRead'])
        ->name('notification-center.read');

    /*
     * Arranging your own dashboard cards. Sits in the plain `auth` group
     * with the other Permission::DEFAULTS screens rather than behind a
     * module: the controller scopes every write to the signed-in user, so
     * there is no one else's dashboard to reach and nothing to grant.
     */
    Route::put('/dashboard/widgets', [DashboardWidgetController::class, 'update'])->name('dashboard.widgets.update');

    // Which Dashboard sections show, and in what order -- same "scoped to
    // the signed-in user, nothing to grant" reasoning as the pins above.
    Route::put('/dashboard/layout', [DashboardLayoutController::class, 'update'])->name('dashboard.layout.update');
    Route::delete('/dashboard/layout', [DashboardLayoutController::class, 'reset'])->name('dashboard.layout.reset');

    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    /*
     * Where this account is signed in. Both routes act on the signed-in user's
     * own session rows and nobody else's -- there is no id in the URL to point
     * somewhere else, by design.
     */
    Route::delete('/profile/devices', [BrowserSessionController::class, 'destroy'])->name('devices.destroy');
    Route::delete('/profile/devices/others', [BrowserSessionController::class, 'destroyOthers'])->name('devices.destroy-others');

    // Keys for connecting Claude. Everyone may make their own -- a token can
    // never reach further than the person who made it.
    Route::post('/profile/mcp-tokens', [McpTokenController::class, 'store'])->name('mcp-tokens.store');
    Route::delete('/profile/mcp-tokens/{token}', [McpTokenController::class, 'destroy'])->name('mcp-tokens.destroy');

    /*
     * Push notification devices. store()/revoke() are called from
     * resources/js/push.js with the raw FCM token, since that is all the
     * browser has; destroy() is the server-rendered "Stop" button,
     * route-model-bound like mcp-tokens above.
     */
    Route::post('/profile/push-tokens', [PushTokenController::class, 'store'])->name('push-tokens.store');
    Route::post('/profile/push-tokens/revoke', [PushTokenController::class, 'revoke'])->name('push-tokens.revoke');
    Route::delete('/profile/push-tokens/{pushToken}', [PushTokenController::class, 'destroy'])->name('push-tokens.destroy');
});

/*
 * Attendance and the personal calendar (staff). Presence comes from the
 * timesheet; see App\Support\AttendanceBook and App\Support\PersonalCalendar.
 */
Route::middleware('auth')->group(function () {
    Route::get('attendance', [\App\Http\Controllers\AttendanceController::class, 'index'])->name('attendance.index');
    Route::post('attendance/tap', [\App\Http\Controllers\AttendanceController::class, 'tap'])->name('attendance.tap');
    Route::post('attendance/leave', [\App\Http\Controllers\AttendanceController::class, 'applyLeave'])->name('attendance.leave');
    Route::delete('attendance/leave/{leave}', [\App\Http\Controllers\AttendanceController::class, 'cancelLeave'])->name('attendance.leave.cancel');

    Route::get('calendar', [\App\Http\Controllers\MeetingController::class, 'calendar'])->name('calendar.index');
    Route::post('calendar/feed/reset', [\App\Http\Controllers\MeetingController::class, 'resetFeed'])->name('calendar.feed.reset');
    Route::get('meetings/create', [\App\Http\Controllers\MeetingController::class, 'create'])->name('meetings.create');
    Route::post('meetings', [\App\Http\Controllers\MeetingController::class, 'store'])->name('meetings.store');
    Route::get('meetings/{meeting}/edit', [\App\Http\Controllers\MeetingController::class, 'edit'])->name('meetings.edit');
    Route::put('meetings/{meeting}', [\App\Http\Controllers\MeetingController::class, 'update'])->name('meetings.update');
    Route::delete('meetings/{meeting}', [\App\Http\Controllers\MeetingController::class, 'destroy'])->name('meetings.destroy');
    Route::get('meetings/{meeting}/{day}', [\App\Http\Controllers\MeetingController::class, 'session'])->where('day', '\d{4}-\d{2}-\d{2}')->name('meetings.session');
    Route::post('meetings/{meeting}/{day}/act', [\App\Http\Controllers\MeetingController::class, 'act'])->where('day', '\d{4}-\d{2}-\d{2}')->name('meetings.act');
    Route::put('meetings/{meeting}/{day}/notes', [\App\Http\Controllers\MeetingController::class, 'notes'])->where('day', '\d{4}-\d{2}-\d{2}')->name('meetings.notes');
});
// The .ics subscription Google / iPhone read: the token is the credential.
Route::get('calendar/feed/{token}.ics', [\App\Http\Controllers\MeetingController::class, 'feed'])->middleware('throttle:60,1')->name('calendar.feed');

/*
 * Where Instagram returns a client after they authorise.
 *
 * One fixed path with no {client}, because Meta matches the redirect URI
 * exactly. Which client this belongs to comes from the session, never the URL
 * -- see InstagramConnectionController for why that distinction is the whole
 * security design.
 */
// No 'auth': a client reconnecting from an ig/{token} link is not signed in.
// The controller sends anyone else without a session to the login page.
Route::get('oauth/instagram/callback', [InstagramConnectionController::class, 'callback'])
    ->name('instagram.callback');

/*
 * Reconnect Instagram without signing in -- the link staff send on WhatsApp
 * when a client's token has expired. Same token-in-path convention as
 * i/{token}; see InstagramLinkController.
 */
Route::get('ig/done', [\App\Http\Controllers\InstagramLinkController::class, 'done'])->name('instagram.link.done');
Route::get('ig/{token}', [\App\Http\Controllers\InstagramLinkController::class, 'show'])
    ->middleware('throttle:30,1')->name('instagram.link');
Route::post('ig/{token}', [\App\Http\Controllers\InstagramLinkController::class, 'start'])
    ->middleware('throttle:10,1')->name('instagram.link.start');

/*
 * Employee / working-admin area. Scoped to the signed-in user. The logs-work
 * middleware admits employees and salary-linked admins; pure admins and
 * clients are refused.
 */
/*
 * The My Editing walkthrough and a video's moves sit outside the logs-work
 * group below on purpose: admins who keep no timesheet watch the guide, save
 * it as a video, and review videos from Editor Updates.
 */
Route::get('my/editing/guide', [MyEditingController::class, 'guide'])->middleware('auth')->name('my.editing.guide');
// Moving a video, and its review: the editor, or an admin reviewing it from
// Editor Updates (EditingController::authorise decides who may).
Route::middleware('auth')->group(function () {
    Route::get('my/editing/board', [MyEditingController::class, 'board'])->name('my.editing.board');
    Route::post('my/editing/{todo}/act', [MyEditingController::class, 'act'])->name('my.editing.act');
    Route::post('my/editing/{todo}/correct', [MyEditingController::class, 'correct'])->name('my.editing.correct');
});

Route::middleware(['auth', 'logs-work', 'recognitions.catchup', 'scheduled-flows.catchup'])->prefix('my')->name('my.')->group(function () {
    Route::get('dashboard', [MyDashboardController::class, 'index'])->name('dashboard');
    Route::get('calendar', [MyCalendarController::class, 'index'])->name('calendar');

    // Own salary + raise history, read only -- no salaries.* module
    // permission required, since it's scoped to the signed-in user and
    // never anyone else's. See My\SalaryController's own doc block.
    Route::get('salary', [MySalaryController::class, 'index'])->name('salary');

    Route::get('timesheet', [MyTimesheetController::class, 'index'])->name('timesheet');
    Route::post('timesheet', [MyTimesheetController::class, 'store'])->name('timesheet.store');
    Route::put('timesheet/{entry}', [MyTimesheetController::class, 'update'])->name('timesheet.update');
    Route::delete('timesheet/{entry}', [MyTimesheetController::class, 'destroy'])->name('timesheet.destroy');

    /*
     * The other half of the same day: the timesheet says what was done, these
     * say what is going to be. Employees write their own -- there is no route
     * here or anywhere else for making somebody else a to-do.
     *
     * status takes the target in a hidden field, one endpoint for every
     * transition. defer is separate because it moves a date, not a state.
     */
    Route::get('todos', [MyTodoController::class, 'index'])->name('todos');
    Route::post('todos', [MyTodoController::class, 'store'])->name('todos.store');
    Route::put('todos/{todo}', [MyTodoController::class, 'update'])->name('todos.update');
    Route::delete('todos/{todo}', [MyTodoController::class, 'destroy'])->name('todos.destroy');
    Route::post('todos/{todo}/status', [MyTodoController::class, 'status'])->name('todos.status');
    Route::post('todos/{todo}/defer', [MyTodoController::class, 'defer'])->name('todos.defer');

    // My Editing: the editors' video board -- see My\EditingController.
    Route::get('editing', [MyEditingController::class, 'index'])->name('editing');
    Route::post('editing', [MyEditingController::class, 'store'])->name('editing.store');
    Route::post('editing/refresh', [MyEditingController::class, 'refresh'])->middleware('throttle:4,1')->name('editing.refresh');
});

/*
 * The team's timesheets, and deciding on a day.
 *
 * Outside the admin group on purpose: a manager is an ordinary employee, and
 * the admin middleware would refuse them before anything else was consulted.
 *
 * Who may decide depends on whose day it is -- that person's own manager, or
 * any admin. That is a per-row question a middleware cannot answer, so
 * TimesheetDayController checks it and aborts. The team screen scopes itself to
 * the signed-in manager's own reports the same way the rest of the my/ area
 * scopes to the signed-in user.
 */
/*
 * Running a shoot from the floor.
 *
 * Outside the module:shoots group on purpose, and outside the my/ group's
 * logs-work middleware too. The people who need this are the crew standing
 * on location, and most of them hold no module permissions at all -- being
 * named on the shoot is the permission, which ShootRunController checks per
 * shoot because no middleware can.
 */
Route::middleware('auth')->group(function () {
    Route::get('my/shoots', [ShootRunController::class, 'index'])->name('my.shoots');
    Route::get('my/shoots/{shoot}/run', [ShootRunController::class, 'show'])->name('my.shoots.run');
    Route::post('my/shoots/{shoot}/on-the-way', [ShootRunController::class, 'depart'])->name('my.shoots.depart');
    Route::post('my/shoots/{shoot}/reached', [ShootRunController::class, 'reached'])->name('my.shoots.reached');
    Route::post('my/shoots/{shoot}/start', [ShootRunController::class, 'start'])->name('my.shoots.start');
    Route::post('my/shoots/{shoot}/focus', [ShootRunController::class, 'focus'])->name('my.shoots.focus');
    Route::post('my/shoots/{shoot}/take', [ShootRunController::class, 'startTake'])->name('my.shoots.take');
    Route::post('my/shoots/{shoot}/videos', [ShootRunController::class, 'storeVideo'])->name('my.shoots.videos.store');
    Route::patch('my/shoots/{shoot}/videos/{video}', [ShootRunController::class, 'renameVideo'])->name('my.shoots.videos.rename');
    Route::get('my/shoots/{shoot}/live', [ShootRunController::class, 'live'])->name('my.shoots.live');
    Route::post('my/shoots/{shoot}/live-link/{script}', [ShootRunController::class, 'shareScript'])->name('my.shoots.script-link');
    Route::patch('my/shoots/{shoot}/scripts/{script}/sections/{section}', [ShootRunController::class, 'updateSection'])->whereNumber('section')->name('my.shoots.script-section');
    Route::post('my/shoots/{shoot}/scripts/{script}/hooks', [\App\Http\Controllers\ScriptHookController::class, 'writeOnSet'])->middleware('throttle:12,1')->name('my.shoots.hooks');
    Route::post('my/shoots/{shoot}/scripts/{script}/hooks/use', [\App\Http\Controllers\ScriptHookController::class, 'useOnSet'])->name('my.shoots.hooks.use');
    Route::post('my/shoots/{shoot}/finish', [ShootRunController::class, 'finish'])->name('my.shoots.finish');
    // Kit from the runner, and the day after the wrap.
    Route::post('my/shoots/{shoot}/kit', [ShootRunController::class, 'addKit'])->name('my.shoots.kit.add');
    Route::delete('my/shoots/{shoot}/kit/{kit}', [ShootRunController::class, 'removeKit'])->name('my.shoots.kit.remove');
    Route::post('my/shoots/{shoot}/kit/pick-up', [ShootRunController::class, 'pickKit'])->name('my.shoots.kit.pick');
    Route::post('my/shoots/{shoot}/kit/return', [ShootRunController::class, 'returnKit'])->name('my.shoots.kit.return');
    Route::post('my/shoots/{shoot}/next', [ShootRunController::class, 'next'])->name('my.shoots.next');
    Route::post('my/shoots/{shoot}/office', [ShootRunController::class, 'office'])->name('my.shoots.office');
    Route::post('my/shoots/{shoot}/footage', [ShootRunController::class, 'footage'])->name('my.shoots.footage');
    Route::post('my/shoots/{shoot}/cancel', [ShootRunController::class, 'cancel'])->name('my.shoots.cancel');
    Route::post('my/shoots/{shoot}/videos/{video}/match', [ShootRunController::class, 'matchVideo'])->name('my.shoots.videos.match');
});

/*
 * Editor Updates: admins see everyone; a manager sees their own team (the
 * controller scopes it), the same rule as my/team and the to-do tracker.
 */
Route::post('nav/favourites', [\App\Http\Controllers\NavFavouriteController::class, 'toggle'])->middleware('auth')->name('nav.favourites');

Route::middleware('auth')->group(function () {
    Route::get('editor-updates', [EditorUpdatesController::class, 'index'])->name('editor-updates');
    Route::get('editor-updates/live', [EditorUpdatesController::class, 'live'])->name('editor-updates.live');
    Route::get('editor-updates/editor/{user}', [EditorUpdatesController::class, 'editor'])->name('editor-updates.editor');
    Route::post('editor-updates/posts', [EditorUpdatesController::class, 'post'])->name('editor-updates.post');
    // An editor's cancel / planner move, approved or refused by an admin (App\Support\VideoRequests).
    Route::post('video-requests/{videoRequest}/approve', [\App\Http\Controllers\VideoRequestController::class, 'approve'])->name('video-requests.approve');
    Route::post('video-requests/{videoRequest}/refuse', [\App\Http\Controllers\VideoRequestController::class, 'refuse'])->name('video-requests.refuse');

    // Video review: upload a cut, comment on moments, approve or send back. See VideoReviewController.
    Route::controller(\App\Http\Controllers\VideoReviewController::class)->group(function () {
        Route::get('reviews', 'index')->name('reviews.index');
        Route::get('reviews/{video}', 'show')->whereNumber('video')->name('reviews.show');
        Route::get('reviews/{video}/live', 'live')->whereNumber('video')->name('reviews.live');
        Route::get('reviews/{video}/file', 'file')->whereNumber('video')->name('reviews.file');
        Route::get('reviews/{video}/poster', 'poster')->whereNumber('video')->name('reviews.poster');
        Route::get('reviews/comments/{comment}/voice', 'voice')->name('reviews.comment.voice');
        Route::post('reviews/comments/{comment}/transcribe', 'transcribe')->name('reviews.comment.transcribe');
        Route::get('reviews/{video}/slides/{n}', 'slide')->whereNumber('video')->whereNumber('n')->name('reviews.slide');
        Route::post('reviews/cards/{todo}/pictures', 'pictures')->name('reviews.pictures');
        Route::post('reviews/cards/{todo}/uploads', 'start')->name('reviews.upload.start');
        Route::post('reviews/uploads/{upload}/chunk', 'chunk')->name('reviews.upload.chunk');
        Route::post('reviews/uploads/{upload}/finish', 'finish')->name('reviews.upload.finish');
        Route::post('reviews/{video}/comments', 'comment')->whereNumber('video')->name('reviews.comment');
        Route::patch('reviews/comments/{comment}', 'resolve')->name('reviews.comment.resolve');
        Route::post('reviews/comments/{comment}/like', 'like')->name('reviews.comment.like');
        Route::put('reviews/comments/{comment}', 'edit')->name('reviews.comment.edit');
        Route::post('reviews/comments/{comment}/fix', 'checkFix')->name('reviews.comment.fix');
        Route::delete('reviews/comments/{comment}', 'forget')->name('reviews.comment.forget');
        Route::post('reviews/{video}/approve', 'approve')->whereNumber('video')->name('reviews.approve');
        Route::delete('reviews/{video}/approve', 'unapprove')->whereNumber('video')->name('reviews.unapprove');
        Route::put('reviews/settings', 'settings')->name('reviews.settings');
        Route::post('reviews/{video}/changes', 'changes')->whereNumber('video')->name('reviews.changes');
        Route::post('reviews/{video}/recheck', 'recheck')->whereNumber('video')->name('reviews.recheck');
    });
    // One video's whole story: by its editing card, or by its planner row.
    Route::get('videos/card/{todo}', [\App\Http\Controllers\VideoTimelineController::class, 'card'])->name('videos.card');
    Route::get('videos/item/{item}', [\App\Http\Controllers\VideoTimelineController::class, 'item'])->name('videos.item');
});

Route::middleware('auth')->group(function () {
    Route::get('my/team', [MyTeamController::class, 'index'])->name('my.team');

    Route::post('timesheets/{employee}/day', [TimesheetDayController::class, 'store'])->name('timesheets.day');

    /*
     * Everybody's to-dos for one day. Here for the same two reasons as the
     * screens above: a manager is an ordinary employee, and recurring.catchup
     * would have somebody generating the studio's invoices by opening a to-do
     * board.
     *
     * One screen rather than the my/team + timesheets/ pair, because unlike
     * timesheets an admin and a manager want the same board and differ only in
     * who appears on it. The controller decides that, and refuses anyone who
     * manages nobody.
     */
    Route::get('todos', [TodoTrackerController::class, 'index'])->name('todos.index');

    /*
     * The one thing the tracker writes. Marking your own work done is a claim;
     * a manager's verdict is what makes it a fact, the same split the timesheet
     * draws between logging a day and deciding one.
     *
     * Whether this person manages that person is a per-row question, so
     * TodoReviewController asks it and aborts rather than a middleware trying.
     */
    Route::post('todos/{todo}/review', [TodoReviewController::class, 'store'])->name('todos.review');
});

/*
 * Scripts. The first module gated by granular permissions rather than by the
 * admin flag, so a writer can reach it without being given the books.
 *
 * Deliberately NOT in the admin group below: the admin middleware would refuse
 * a writer before any permission was consulted. Deliberately without
 * recurring.catchup too -- that generates the studio's invoices on the first
 * request of the day, and opening a script should never bill anybody.
 *
 * scopeBindings() makes {section} resolve only within its {script}, so a
 * section id from another script is a 404 rather than something the controller
 * has to remember to check.
 *
 * URI segment is "writing", not "scripts", even though every route name,
 * controller and view still says Script -- Hostinger's edge WAF returns a
 * flat 403 for any path starting /scripts/, before the request ever reaches
 * Laravel (confirmed by curl: /scripts/208 and /scripts/create both 403 at
 * the edge, while /scripts alone and /scripts-import-keep, which contain no
 * literal "/scripts/", pass through). That took every script detail, edit
 * and create page down in production with no trace in this app's own logs.
 * Renaming the URI is the only fix available -- there is no access to the
 * host's WAF rules to change instead.
 */
Route::middleware(['auth', 'module:scripts,view'])->scopeBindings()->group(function () {
    Route::get('writing', [ScriptController::class, 'index'])->name('scripts.index');

    // Reel Transcriber: a reel's words (also the transcribe_reel MCP tool). Before {script}.
    Route::get('writing/transcribe', [\App\Http\Controllers\ReelTranscriptController::class, 'index'])->name('reel-transcripts.index');
    Route::post('writing/transcribe', [\App\Http\Controllers\ReelTranscriptController::class, 'store'])->middleware('throttle:10,1')->name('reel-transcripts.store');
    Route::get('writing/transcribe/{reelTranscript}', [\App\Http\Controllers\ReelTranscriptController::class, 'show'])->name('reel-transcripts.show');
    Route::post('writing/transcribe/{reelTranscript}/again', [\App\Http\Controllers\ReelTranscriptController::class, 'again'])->middleware('throttle:10,1')->name('reel-transcripts.again');

    // Before the {script} route, or "create"/"import-keep" bind as a script id.
    Route::get('writing/create', [ScriptController::class, 'create'])
        ->middleware('module:scripts,create')->name('scripts.create');
    Route::post('writing', [ScriptController::class, 'store'])
        ->middleware('module:scripts,create')->name('scripts.store');

    Route::middleware('module:scripts,create')->group(function () {
        Route::get('writing/import-keep', [GoogleKeepImportController::class, 'create'])->name('scripts.import-keep.create');
        Route::post('writing/import-keep', [GoogleKeepImportController::class, 'store'])->name('scripts.import-keep.store');
    });

    // Writer desk and the studio's approval board. Before {script}, or
    // "desk"/"approvals" would bind as a script id.
    Route::get('writing/desk', [\App\Http\Controllers\WriterDeskController::class, 'index'])->name('scripts.desk');
    Route::get('writing/desk/{client}', [\App\Http\Controllers\WriterDeskController::class, 'client'])->name('scripts.desk.client');
    Route::post('writing/desk/{client}', [\App\Http\Controllers\WriterDeskController::class, 'store'])
        ->middleware('module:scripts,create')->name('scripts.desk.store');
    Route::post('writing/desk/{client}/content-plan', [\App\Http\Controllers\WriterDeskController::class, 'saveContentPlan'])
        ->name('scripts.desk.content-plan');
    Route::get('writing/approvals', [\App\Http\Controllers\ScriptApprovalBoardController::class, 'index'])->name('scripts.approvals');
    Route::post('writing/approvals/{script}/move', [\App\Http\Controllers\ScriptApprovalBoardController::class, 'move'])->name('scripts.approvals.move');

    Route::get('writing/{script}', [ScriptController::class, 'show'])->name('scripts.show');
    Route::get('writing/{script}/review', [\App\Http\Controllers\ScriptApprovalBoardController::class, 'review'])->name('scripts.review');
    Route::post('writing/{script}/decide', [\App\Http\Controllers\ScriptApprovalBoardController::class, 'decide'])->name('scripts.decide');
    Route::post('writing/{script}/submit', [ScriptController::class, 'submit'])
        ->middleware('module:scripts,edit')->name('scripts.submit');
    Route::post('writing/{script}/highlights', [\App\Http\Controllers\ScriptApprovalBoardController::class, 'storeHighlight'])->name('scripts.highlights.store');
    Route::patch('writing/{script}/highlights/{highlight}/resolve', [\App\Http\Controllers\ScriptApprovalBoardController::class, 'resolveHighlight'])->name('scripts.highlights.resolve');

    // Hook ideas from Gemini (inside the monthly limit) -- see ScriptHookController.
    Route::post('writing/{script}/hooks', [\App\Http\Controllers\ScriptHookController::class, 'write'])->middleware('throttle:12,1')->name('scripts.hooks');
    Route::post('writing/{script}/hooks/use', [\App\Http\Controllers\ScriptHookController::class, 'use'])->name('scripts.hooks.use');

    Route::post('writing/{script}/comments', [ScriptCommentController::class, 'store'])
        ->middleware('module:scripts,comment')->name('scripts.comments.store');

    // Which Notion reel this script is (VideoLinker matches most; this settles the rest).
    Route::post('writing/{script}/notion-reel', [ScriptController::class, 'linkNotionReel'])
        ->middleware('module:scripts,edit')->name('scripts.notion-reel');

    // The live link for the shoot (set/{token}): turn on / off.
    Route::post('writing/{script}/live-link', [ScriptController::class, 'shareLive'])
        ->middleware('module:scripts,edit')->name('scripts.live-link');
    Route::delete('writing/{script}/live-link', [ScriptController::class, 'unshareLive'])
        ->middleware('module:scripts,edit')->name('scripts.live-link.revoke');

    Route::get('writing/{script}/edit', [ScriptController::class, 'edit'])
        ->middleware('module:scripts,edit')->name('scripts.edit');
    Route::put('writing/{script}', [ScriptController::class, 'update'])
        ->middleware('module:scripts,edit')->name('scripts.update');
    Route::delete('writing/{script}', [ScriptController::class, 'destroy'])
        ->middleware('module:scripts,delete')->name('scripts.destroy');

    // Puts the script in its client's approval queue -- see
    // Script::markSentToClient() and Client\ScriptApprovalController. Its own
    // ability rather than riding on "edit": a writer who can rewrite a script
    // should not necessarily be the one deciding it is finished enough to put
    // in front of the client.
    Route::post('writing/{script}/send-to-client', [ScriptController::class, 'sendToClient'])
        ->middleware('module:scripts,approve')->name('scripts.send-to-client');

    // Issuing/closing a client's no-login script approval link -- a client
    // concern, not a {script} one, so it lives on {client} rather than
    // nested under one script the way send-to-client is.
    Route::post('clients/{client}/scripts/link', [ClientScriptApprovalLinkController::class, 'issue'])
        ->middleware('module:scripts,approve')->name('clients.scripts.link');
    Route::delete('clients/{client}/scripts/link', [ClientScriptApprovalLinkController::class, 'revoke'])
        ->middleware('module:scripts,approve')->name('clients.scripts.link.revoke');

    // The editor's own endpoints. All JSON, all behind the edit ability.
    Route::middleware('module:scripts,edit')->group(function () {
        Route::post('writing/{script}/sections', [ScriptSectionController::class, 'store'])->name('scripts.sections.store');
        Route::post('writing/{script}/sections/reorder', [ScriptSectionController::class, 'reorder'])->name('scripts.sections.reorder');
        Route::patch('writing/{script}/sections/{section}', [ScriptSectionController::class, 'update'])->name('scripts.sections.update');
        Route::delete('writing/{script}/sections/{section}', [ScriptSectionController::class, 'destroy'])->name('scripts.sections.destroy');
    });
});

/*
 * The client area.
 *
 * Outside the admin group for the obvious reason, and outside
 * recurring.catchup for a much less obvious one: that middleware generates the
 * studio's due recurring invoices as a side effect of somebody loading a page.
 * The invoice routes carry it, and a client downloading their own PDF through
 * that group would silently issue the studio's monthly invoices to everybody
 * else. Nothing in here may ever join that group.
 *
 * Ownership is not enforced by these routes. There is no {client} in any path;
 * every controller reads the signed-in user's own client_id, so there is no id
 * to tamper with. See App\Http\Controllers\Client\Concerns\ResolvesClient.
 */
Route::middleware(['auth', 'client'])->prefix('client')->name('client.')->group(function () {
    /*
     * `portal:<section>` is the studio's per-client choice about which of
     * these screens this particular client has at all -- see
     * Client::PORTAL_SECTIONS and EnsurePortalSectionEnabled. Every route
     * below carries one except the dashboard, which is where a client
     * lands on sign-in and so cannot be turned off.
     *
     * Named on each route rather than grouped by section: several sections
     * are one route, and the two that are not (Shoots' request, Social's
     * connect/disconnect and the two Instagram screens) read more clearly
     * saying which section they belong to than nested inside a group that
     * says it once.
     */
    Route::get('/', [ClientDashboardController::class, 'index'])->name('dashboard');
    Route::get('invoices', [ClientInvoiceController::class, 'index'])->name('invoices')->middleware('portal:invoices');
    Route::get('invoices/{invoice}/pdf', [ClientInvoiceController::class, 'pdf'])->name('invoices.pdf')->middleware('portal:invoices');
    Route::get('work', [ClientWorkController::class, 'index'])->name('work')->middleware('portal:work');
    Route::get('setup', [\App\Http\Controllers\Client\SetupController::class, 'index'])->name('setup')->middleware('portal:setup');
    Route::get('shoots', [ClientShootController::class, 'index'])->name('shoots')->middleware('portal:shoots');
    Route::post('shoots/request', [ClientShootRequestController::class, 'store'])->name('shoots.request')->middleware('portal:shoots');

    Route::get('content-calendar', [ClientContentCalendarController::class, 'index'])->name('content-calendar')->middleware('portal:content-calendar');
    Route::get('portfolio', [ClientPortfolioController::class, 'index'])->name('portfolio')->middleware('portal:portfolio');

    Route::get('social', [ClientSocialController::class, 'index'])->name('social')->middleware('portal:social');
    Route::post('social/instagram/connect', [ClientInstagramConnectionController::class, 'connect'])->name('instagram.connect')->middleware('portal:social');
    Route::delete('social/instagram', [ClientInstagramConnectionController::class, 'destroy'])->name('instagram.disconnect')->middleware('portal:social');

    // Read-only self-service versions of the staff Instagram Insights and
    // Monthly Report screens -- see Client\InstagramInsightsController and
    // Client\MonthlyReportController for exactly what's stripped out of
    // each (Sync now, portfolio actions, the section checklist, the note
    // editor, WhatsApp delivery) and why.
    //
    // Both hang off Social, which is the only screen that links to them
    // and the only sidebar row either has -- see Client::PORTAL_SECTIONS.
    Route::get('instagram/insights', [ClientInstagramInsightsController::class, 'show'])->name('instagram.insights')->middleware('portal:social');
    Route::get('instagram/report', [ClientMonthlyReportController::class, 'show'])->name('instagram.report')->middleware('portal:social');
    Route::get('instagram/report/pdf', [ClientMonthlyReportController::class, 'pdf'])->name('instagram.report.pdf')->middleware('portal:social');

    /*
     * The brand brief. Static segments and no {client}, by design and for the
     * same reason as everything above it: the controller reads the signed-in
     * user's own client_id, so there is no id in the URL to swap for someone
     * else's.
     *
     * Two write routes against one form. Which one was posted to is what tells
     * ClientBriefRequest whether to enforce the required questions -- a saved
     * draft may be as empty as the client likes, a submission may not.
     *
     * Both are POST rather than the PUT that saving a record would normally
     * take, because the two buttons are one form switched by `formaction`, and
     * a form carrying Laravel's _method=PUT field cannot post to a route that
     * is not also PUT. A hidden field rewritten by JavaScript would restore the
     * verb at the cost of making the submit path depend on script running.
     */
    Route::get('brief', [ClientBriefController::class, 'edit'])->name('brief')->middleware('portal:brief');
    Route::post('brief', [ClientBriefController::class, 'update'])->name('brief.update')->middleware('portal:brief');
    Route::post('brief/submit', [ClientBriefController::class, 'submit'])->name('brief.submit')->middleware('portal:brief');

    /*
     * Script approvals: every script titled waiting on this client, and each
     * one's own page to read it and decide. {script} is a plain int, not a
     * route model binding -- ClientScriptApprovalController resolves it
     * through this client's own query, same reasoning as the invoice routes
     * above: another client's script id must 404 rather than ever be loaded.
     */
    Route::get('scripts', [ClientScriptApprovalController::class, 'index'])->name('scripts')->middleware('portal:scripts');
    Route::get('scripts/{script}', [ClientScriptApprovalController::class, 'show'])->name('scripts.show')->middleware('portal:scripts');
    Route::post('scripts/{script}/comment', [ClientScriptApprovalController::class, 'comment'])->name('scripts.comment')->middleware('portal:scripts');
    Route::post('scripts/{script}/approve', [ClientScriptApprovalController::class, 'approve'])->name('scripts.approve')->middleware('portal:scripts');
    Route::post('scripts/{script}/request-changes', [ClientScriptApprovalController::class, 'requestChanges'])->name('scripts.request-changes')->middleware('portal:scripts');
    Route::post('scripts/{script}/highlights', [ClientScriptApprovalController::class, 'highlight'])->name('scripts.highlights')->middleware(['portal:scripts', 'throttle:60,1']);

    /*
     * Proposals the studio has sent, read and commented on inside the
     * portal. {proposal} is a plain int for the same reason as {script}
     * above -- see Client\ProposalController.
     */
    Route::get('proposals', [ClientProposalController::class, 'index'])->name('proposals')->middleware('portal:proposals');
    Route::get('proposals/{proposal}', [ClientProposalController::class, 'show'])->name('proposals.show')->middleware('portal:proposals');
    Route::get('proposals/{proposal}/pdf', [ClientProposalController::class, 'pdf'])->name('proposals.pdf')->middleware('portal:proposals');
    Route::post('proposals/{proposal}/comments', [ClientProposalController::class, 'comment'])->name('proposals.comment')->middleware('portal:proposals');
});

/*
 * Shoots and Equipment. Same shape as Scripts above, and outside the admin
 * group for the same two reasons: the admin middleware would refuse a camera
 * operator before any permission was consulted, and recurring.catchup would
 * have somebody opening a call sheet on set generating the studio's invoices.
 */
Route::middleware(['auth', 'module:shoots,view'])->scopeBindings()->group(function () {
    Route::get('shoots', [ShootController::class, 'index'])->name('shoots.index');

    // Before {shoot}, or "calendar" binds as a shoot id.
    Route::get('shoots/calendar', [ShootCalendarController::class, 'index'])->name('shoots.calendar');
    Route::get('shoots/crew', [\App\Http\Controllers\ShootCrewRecordController::class, 'index'])->name('shoots.crew-record');

    /*
     * "Sync from Notion" on the Shoots screen. One action: fetch Notion's
     * Shoots database, map clients, import into real Shoot rows. There is
     * no separate Notion Shoots page any more -- see NotionShootImporter.
     */
    Route::post('shoots/sync-notion', [NotionShootController::class, 'sync'])
        ->middleware('module:shoots,create')->name('shoots.sync-notion');

    // Before {shoot}, or "create" binds as a shoot id.
    Route::get('shoots/create', [ShootController::class, 'create'])
        ->middleware('module:shoots,create')->name('shoots.create');
    Route::post('shoots', [ShootController::class, 'store'])
        ->middleware('module:shoots,create')->name('shoots.store');

    Route::get('shoots/{shoot}', [ShootController::class, 'show'])->name('shoots.show');
    Route::get('shoots/{shoot}/call-sheet', [CallSheetController::class, 'show'])->name('shoots.call-sheet');

    Route::get('shoots/{shoot}/edit', [ShootController::class, 'edit'])
        ->middleware('module:shoots,edit')->name('shoots.edit');
    Route::put('shoots/{shoot}', [ShootController::class, 'update'])
        ->middleware('module:shoots,edit')->name('shoots.update');
    Route::delete('shoots/{shoot}', [ShootController::class, 'destroy'])
        ->middleware('module:shoots,delete')->name('shoots.destroy');

    // Planning who and what goes: producer work.
    Route::middleware('module:shoots,edit')->group(function () {
        Route::post('shoots/{shoot}/crew', [ShootCrewController::class, 'store'])->name('shoots.crew.store');
        // Not scoped by the group: scopeBindings() would look for Shoot::crews(),
        // and the relation is crew(). ShootCrewController::destroy() checks the
        // row belongs to this shoot instead.
        Route::delete('shoots/{shoot}/crew/{crew}', [ShootCrewController::class, 'destroy'])
            ->withoutScopedBindings()->name('shoots.crew.destroy');
        Route::post('shoots/{shoot}/kit', [ShootKitController::class, 'store'])->name('shoots.kit.store');
        Route::post('shoots/{shoot}/kit/bulk-add', [ShootKitController::class, 'storeMany'])->name('shoots.kit.store-many');
        Route::post('shoots/{shoot}/kit/usual', [ShootKitController::class, 'storeUsual'])->name('shoots.kit.usual');
        Route::delete('shoots/{shoot}/kit/{kit}', [ShootKitController::class, 'destroy'])->name('shoots.kit.destroy');
        Route::post('shoots/{shoot}/cancel', [ShootController::class, 'cancel'])->name('shoots.cancel');
        Route::post('shoots/{shoot}/kit-waive', [ShootController::class, 'waiveKit'])->name('shoots.kit.waive');
        Route::post('shoots/{shoot}/together', [ShootController::class, 'together'])->name('shoots.together');
        Route::delete('shoots/{shoot}/together', [ShootController::class, 'untogether'])->name('shoots.untogether');
    });

    /*
     * Ticking the list needs only view. The crew tick their own kit -- that was
     * the whole ask -- while what goes on the list stays the producer's.
     */
    Route::post('shoots/{shoot}/kit/{kit}/check-out', [ShootKitController::class, 'checkOut'])->name('shoots.kit.check-out');
    Route::post('shoots/{shoot}/kit/{kit}/undo', [ShootKitController::class, 'undoCheckOut'])->name('shoots.kit.undo');
    Route::post('shoots/{shoot}/kit/{kit}/check-in', [ShootKitController::class, 'checkIn'])->name('shoots.kit.check-in');
    Route::post('shoots/{shoot}/kit-bulk', [ShootKitController::class, 'bulk'])->name('shoots.kit.bulk');
});

/*
 * Who is about to run out of content, and is a shoot booked in time --
 * read-only over App\Support\ContentForecast, so `view` is the only
 * ability the module has anything to grant.
 */
/*
 * Chakra Planner: the desktop app's page here -- download, signed-in
 * computers, and (manage) its Ably key and Notion webhook. The planner
 * itself is the app; see routes/planner-api.php.
 */
Route::middleware(['auth', 'module:planner,view'])->prefix('planner')->name('planner.')->group(function () {
    // The planner itself, in the browser: the same endpoints the desktop app
    // calls (Api\Planner\*), signed in by the portal session instead of a token.
    Route::get('/', [\App\Http\Controllers\PlannerPageController::class, 'web'])->name('index');
    Route::get('data/meta', [\App\Http\Controllers\Api\Planner\PlannerAppController::class, 'meta'])->name('data.meta');
    Route::post('data/refresh', [\App\Http\Controllers\Api\Planner\PlannerAppController::class, 'refresh'])->name('data.refresh');
    Route::get('data/items', [\App\Http\Controllers\Api\Planner\PlannerItemController::class, 'index'])->name('data.items');
    Route::get('data/items/{item}', [\App\Http\Controllers\Api\Planner\PlannerItemController::class, 'show'])->whereNumber('item')->name('data.item');
    Route::patch('data/items/{item}', [\App\Http\Controllers\Api\Planner\PlannerItemController::class, 'update'])->whereNumber('item')->name('data.move');
    Route::post('data/items', [\App\Http\Controllers\Api\Planner\PlannerItemController::class, 'store'])->name('data.store');
    Route::post('data/items/{item}/captions', [\App\Http\Controllers\Api\Planner\PlannerCaptionController::class, 'write'])->whereNumber('item')->name('data.captions');
    Route::put('data/items/{item}/caption', [\App\Http\Controllers\Api\Planner\PlannerCaptionController::class, 'save'])->whereNumber('item')->name('data.caption');
    Route::get('setup', [\App\Http\Controllers\PlannerPageController::class, 'index'])->name('setup');
    Route::delete('sessions/{session}', [\App\Http\Controllers\PlannerPageController::class, 'revokeSession'])->whereNumber('session')->name('sessions.destroy');
    Route::middleware('module:planner,manage')->group(function () {
        Route::put('settings', [\App\Http\Controllers\PlannerPageController::class, 'updateSettings'])->name('settings');
        Route::delete('webhook', [\App\Http\Controllers\PlannerPageController::class, 'forgetWebhook'])->name('webhook.forget');
    });
});

Route::middleware(['auth', 'module:forecast,view'])->group(function () {
    Route::get('forecast', [ForecastController::class, 'index'])->name('forecast.index');
    Route::get('forecast/{client}', [ForecastController::class, 'show'])->name('forecast.show');
});

/*
 * Occasion clients' jobs -- see DeliveryController's own doc block.
 */
Route::middleware(['auth', 'module:deliveries,view'])->group(function () {
    Route::get('deliveries', [DeliveryController::class, 'index'])->name('deliveries.index');
    Route::get('deliveries/{client}', [DeliveryController::class, 'show'])->name('deliveries.show');
});

/*
 * Clients, and the logins the studio holds on their behalf.
 *
 * Moved out of the admin group so an account manager can keep client records
 * without being handed the books. Outside recurring.catchup for the reason
 * every non-admin group is: opening a client record must not issue the
 * studio's monthly invoices.
 *
 * The credentials routes carry their own ability. Somebody who tidies client
 * details has no reason to read their Instagram password, and the day one is
 * misused the list of people who could have seen it should be short.
 */
Route::middleware(['auth', 'module:clients,view'])->scopeBindings()->group(function () {
    Route::get('clients', [ClientController::class, 'index'])->name('clients.index');

    // Before {client}, or "create" binds as a client id.
    Route::get('clients/create', [ClientController::class, 'create'])
        ->middleware('module:clients,create')->name('clients.create');
    Route::post('clients', [ClientController::class, 'store'])
        ->middleware('module:clients,create')->name('clients.store');

    // Mandatory setup for every DM client (Google Business Profile, Meta ad account, ...).
    Route::get('client-setup', [\App\Http\Controllers\ClientSetupController::class, 'index'])->name('client-setup.index');
    Route::post('client-setup/{client}/dm', [\App\Http\Controllers\ClientSetupController::class, 'toggleDm'])
        ->middleware('module:clients,edit')->name('client-setup.dm');
    Route::post('client-setup/{client}/manager', [\App\Http\Controllers\ClientSetupController::class, 'setManager'])
        ->middleware('module:clients,manage')->name('client-setup.manager');
    Route::post('client-setup/items', [\App\Http\Controllers\ClientSetupController::class, 'storeItem'])->name('client-setup.items.store');
    Route::put('client-setup/items/{item}', [\App\Http\Controllers\ClientSetupController::class, 'updateItem'])->name('client-setup.items.update');
    Route::post('client-setup/items/{item}/toggle', [\App\Http\Controllers\ClientSetupController::class, 'toggleItem'])->name('client-setup.items.toggle');
    // After the items routes, or "items" binds as a client.
    Route::put('client-setup/{client}/{item}', [\App\Http\Controllers\ClientSetupController::class, 'update'])
        ->middleware('module:clients,edit')->withoutScopedBindings()->name('client-setup.update');

    Route::get('clients/{client}', [ClientController::class, 'show'])->name('clients.show');

    // Brand kit (Google Drive): anyone who can open the client can download; changing it is `edit`.
    Route::get('clients/{client}/brand/{asset}/download', [\App\Http\Controllers\BrandAssetController::class, 'download'])
->withoutScopedBindings()        ->name('clients.brand.download');
    Route::post('clients/{client}/brand', [\App\Http\Controllers\BrandAssetController::class, 'store'])
        ->middleware('module:clients,edit')->name('clients.brand.store');
    Route::post('clients/{client}/brand/sync', [\App\Http\Controllers\BrandAssetController::class, 'sync'])
        ->middleware('module:clients,edit')->name('clients.brand.sync');
    Route::patch('clients/{client}/brand/{asset}', [\App\Http\Controllers\BrandAssetController::class, 'update'])
        ->middleware('module:clients,edit')->withoutScopedBindings()->name('clients.brand.update');
    Route::post('clients/{client}/brand/{asset}/logo', [\App\Http\Controllers\BrandAssetController::class, 'logo'])
        ->middleware('module:clients,edit')->withoutScopedBindings()->name('clients.brand.logo');
    Route::delete('clients/{client}/brand/{asset}', [\App\Http\Controllers\BrandAssetController::class, 'destroy'])
        ->middleware('module:clients,edit')->withoutScopedBindings()->name('clients.brand.destroy');

    Route::get('clients/{client}/edit', [ClientController::class, 'edit'])
        ->middleware('module:clients,edit')->name('clients.edit');
    Route::match(['put', 'patch'], 'clients/{client}', [ClientController::class, 'update'])
        ->middleware('module:clients,edit')->name('clients.update');
    // The name the public website shows -- its own small form, beside the main one.
    Route::patch('clients/{client}/display-name', [ClientController::class, 'updateDisplayName'])
        ->middleware('module:clients,edit')->name('clients.display-name');
    Route::delete('clients/{client}', [ClientController::class, 'destroy'])
        ->middleware('module:clients,delete')->name('clients.destroy');

    /*
     * Instagram analytics. Reading needs only `view` -- it is a local cache
     * read, not a call to Instagram, so it is no more sensitive than any other
     * client screen. Syncing is `edit`: it spends the account's API quota and
     * writes rows, which is a step above merely looking at a chart.
     */
    Route::get('clients/{client}/instagram/insights', [InstagramInsightsController::class, 'show'])
        ->name('instagram.insights');
    // throttle:10,1 is a request-rate ceiling, not the real throttle -- the
    // one that matters is SocialAccount::canSyncNow(), configurable at Setup
    // → Instagram. This is only here so the route itself cannot be hammered
    // by something faster than a person clicking a button.
    Route::post('clients/{client}/instagram/insights/sync', [InstagramInsightsController::class, 'sync'])
        ->middleware(['module:clients,edit', 'throttle:10,1'])->name('instagram.insights.sync');

    /*
     * Monthly report: the same cached data as Insights, reshaped for one
     * calendar month with an audience section and a downloadable PDF.
     * These editing routes (the section checklist, the note, sending it
     * elsewhere over WhatsApp) stay studio-only -- a client's own read-only
     * copy of this same screen is the client. group's instagram.report,
     * not one of these.
     */
    Route::get('clients/{client}/instagram/report', [MonthlyReportController::class, 'show'])
        ->name('instagram.report');
    Route::post('clients/{client}/instagram/report/note', [MonthlyReportController::class, 'updateNote'])
        ->middleware('module:clients,edit')->name('instagram.report.note');
    Route::post('clients/{client}/instagram/report/note/draft', [MonthlyReportController::class, 'draftNote'])
        ->middleware('module:clients,edit')->name('instagram.report.note.draft');
    Route::get('clients/{client}/instagram/report/pdf', [MonthlyReportController::class, 'pdf'])
        ->name('instagram.report.pdf');
    // Persists the report screen's current section checklist as this
    // client's new default -- an editorial decision about what this client
    // sees, same ability as the note.
    Route::post('clients/{client}/instagram/report/sections', [MonthlyReportController::class, 'updateSections'])
        ->middleware('module:clients,edit')->name('instagram.report.sections');
    Route::post('clients/{client}/instagram/report/whatsapp', [MonthlyReportController::class, 'sendWhatsapp'])
        ->middleware(['module:clients,edit', 'throttle:10,1'])->name('instagram.report.whatsapp');
    // The report's share link, made on demand for Copy / Preview / Send from my phone.
    Route::post('clients/{client}/instagram/report/link', [MonthlyReportController::class, 'shareLink'])
        ->middleware('module:clients,edit')->name('instagram.report.link');

    // Stored logins. scopeBindings() means a credential belonging to another
    // client 404s on the binding, before the controller runs.
    Route::middleware('module:clients,credentials')->group(function () {
        Route::post('clients/{client}/credentials', [ClientCredentialController::class, 'store'])->name('clients.credentials.store');
        Route::put('clients/{client}/credentials/{credential}', [ClientCredentialController::class, 'update'])->name('clients.credentials.update');
        Route::delete('clients/{client}/credentials/{credential}', [ClientCredentialController::class, 'destroy'])->name('clients.credentials.destroy');
        Route::post('clients/{client}/credentials/{credential}/reveal', [ClientCredentialController::class, 'reveal'])->name('clients.credentials.reveal');
    });

    /*
     * The brand brief the studio holds on a client.
     *
     * Export needs only view: it is the same answers already rendered on the
     * client's page, in a shape that can be pasted into a script document.
     * Handing out or closing the public link is `edit`, because it decides who
     * outside the studio can write to that record.
     */
    Route::get('clients/{client}/brief/export', [ClientBriefLinkController::class, 'export'])->name('clients.brief.export');

    Route::middleware('module:clients,edit')->group(function () {
        Route::post('clients/{client}/brief/link', [ClientBriefLinkController::class, 'issue'])->name('clients.brief.link');
        Route::post('clients/{client}/brief/nudge', [ClientBriefLinkController::class, 'nudge'])->name('clients.brief.nudge');
        Route::delete('clients/{client}/brief/link', [ClientBriefLinkController::class, 'revoke'])->name('clients.brief.link.revoke');
        Route::post('clients/{client}/brief/reopen', [ClientBriefLinkController::class, 'reopen'])->name('clients.brief.reopen');
    });

    /*
     * Connecting a client's Instagram account.
     *
     * Behind `manage`, matching the client-login routes: authorising the
     * studio to read somebody's Instagram is the same order of act as issuing
     * them a password, and a bigger one than correcting a phone number.
     *
     * The callback is registered separately below -- Meta allows one exact
     * redirect URI, so it cannot carry a {client}.
     */
    Route::middleware('module:clients,manage')->group(function () {
        Route::post('clients/{client}/social/instagram/connect', [InstagramConnectionController::class, 'connect'])
            ->name('instagram.connect');
        Route::delete('clients/{client}/social/instagram', [InstagramConnectionController::class, 'destroy'])
            ->name('instagram.disconnect');
    });

    /*
     * Issuing and revoking a client's login. Behind `manage` rather than
     * `edit`, because it creates a user account that can sign in -- a bigger
     * act than correcting a phone number.
     */
    Route::middleware('module:clients,manage')->group(function () {
        Route::post('clients/{client}/login', [ClientLoginController::class, 'store'])->name('clients.login.store');
        Route::put('clients/{client}/login', [ClientLoginController::class, 'updatePassword'])->name('clients.login.password');
        Route::delete('clients/{client}/login', [ClientLoginController::class, 'destroy'])->name('clients.login.destroy');
    });

    /*
     * Who a client's own dashboard names as "Your team". Same manage-only
     * bar as the login above -- both put something in front of a client
     * that a coordinator merely keeping records tidy should not decide.
     */
    Route::middleware('module:clients,manage')->group(function () {
        Route::post('clients/{client}/team', [ClientTeamMemberController::class, 'store'])->name('clients.team.store');
        // {teamMember}, not {user} -- this group's scopeBindings() (see the
        // surrounding module:clients,view group) resolves a second bound
        // parameter by guessing $client->{plural of the segment name}(),
        // so the segment is named to match Client::teamMembers() exactly.
        // Named anything else, the guess (e.g. $client->users(), which does
        // not exist) throws instead of resolving -- and as a real benefit,
        // not just a naming trick: this also means a user id belonging to
        // someone else's team 404s here rather than detaching the wrong row.
        Route::delete('clients/{client}/team/{teamMember}', [ClientTeamMemberController::class, 'destroy'])->name('clients.team.destroy');
    });
});

Route::middleware(['auth', 'module:equipment,view'])->group(function () {
    Route::get('equipment', [EquipmentController::class, 'index'])->name('equipment.index');
    Route::post('equipment', [EquipmentController::class, 'store'])
        ->middleware('module:equipment,create')->name('equipment.store');
    Route::put('equipment/{equipment}', [EquipmentController::class, 'update'])
        ->middleware('module:equipment,edit')->name('equipment.update');
    Route::delete('equipment/{equipment}', [EquipmentController::class, 'destroy'])
        ->middleware('module:equipment,delete')->name('equipment.destroy');
});

/*
 * Website content: what the public landing page and /portfolio show.
 * The paths are prefixed so neither can shadow the public /portfolio route.
 */
Route::middleware(['auth', 'module:portfolio,view'])->group(function () {
    Route::get('portfolio-items', [PortfolioItemController::class, 'index'])->name('portfolio.index');
    // Recent Instagram posts for the client picked on the create/edit form --
    // see PortfolioItemController::instagramMedia(). Sits at `view` like the
    // rest of this group; the controller itself asserts create-or-edit, since
    // there is no single ability that names "can see the picker".
    // One client reel straight into the portfolio (the dashboard's "Ready for the portfolio").
    Route::post('portfolio-items/from-instagram/{media}', [PortfolioItemController::class, 'addFromInstagram'])
        ->middleware('module:portfolio,create')->name('portfolio.add-media');
    Route::get('portfolio-items/instagram-media', [PortfolioItemController::class, 'instagramMedia'])
        ->name('portfolio.instagram-media');
    Route::get('portfolio-items/create', [PortfolioItemController::class, 'create'])
        ->middleware('module:portfolio,create')->name('portfolio.create');
    Route::post('portfolio-items', [PortfolioItemController::class, 'store'])
        ->middleware('module:portfolio,create')->name('portfolio.store');
    Route::get('portfolio-items/{portfolio}/edit', [PortfolioItemController::class, 'edit'])
        ->middleware('module:portfolio,edit')->name('portfolio.edit');
    Route::put('portfolio-items/{portfolio}', [PortfolioItemController::class, 'update'])
        ->middleware('module:portfolio,edit')->name('portfolio.update');
    Route::post('portfolio-items/{portfolio}/regenerate-creative', [PortfolioItemController::class, 'regenerateCreative'])
        ->middleware('module:portfolio,edit')->name('portfolio.regenerate-creative');
    Route::delete('portfolio-items/{portfolio}', [PortfolioItemController::class, 'destroy'])
        ->middleware('module:portfolio,delete')->name('portfolio.destroy');

    /*
     * Categories sit behind `manage` rather than `edit`. Renaming a category
     * re-labels every piece filed under it on the public site, which is a
     * different act from correcting one case study.
     */
    Route::middleware('module:portfolio,manage')->group(function () {
        Route::get('portfolio-categories', [PortfolioCategoryController::class, 'index'])->name('portfolio-categories.index');
        Route::post('portfolio-categories', [PortfolioCategoryController::class, 'store'])->name('portfolio-categories.store');
        Route::put('portfolio-categories/{portfolioCategory}', [PortfolioCategoryController::class, 'update'])->name('portfolio-categories.update');
        Route::delete('portfolio-categories/{portfolioCategory}', [PortfolioCategoryController::class, 'destroy'])->name('portfolio-categories.destroy');
    });
});


/*
 * Master lists shared across the app -- platforms, formats, objectives,
 * service types, industries and tags, all one screen switched by ?type=.
 * Everything behind `manage`: these lists feed dropdowns everywhere, so
 * renaming one term reaches screens the person editing it may never open.
 */
Route::middleware(['auth', 'module:taxonomy,view'])->group(function () {
    Route::get('master-data', [TaxonomyTermController::class, 'index'])->name('taxonomy.index');

    Route::middleware('module:taxonomy,manage')->group(function () {
        Route::post('master-data', [TaxonomyTermController::class, 'store'])->name('taxonomy.store');
        Route::put('master-data/{taxonomyTerm}', [TaxonomyTermController::class, 'update'])->name('taxonomy.update');
        Route::delete('master-data/{taxonomyTerm}', [TaxonomyTermController::class, 'destroy'])->name('taxonomy.destroy');
    });
});

/*
 * Comment & Message Checker -- Instagram DMs and comments, account by
 * account. Not behind a module permission: who sees it is decided by the
 * checker's own people list (InboxDesk), so whoever does the duty needs no
 * extra grant. Setting it up (accounts, checks, people) is admin-only.
 */
Route::middleware(['auth', 'routines.catchup'])->prefix('inbox-check')->name('inbox-desk.')->group(function () {
    Route::get('/', [InboxDeskController::class, 'index'])->name('index');
    Route::get('state', [InboxDeskController::class, 'state'])->name('state');
    Route::get('guide', [InboxDeskController::class, 'guide'])->name('guide');
    Route::post('{occurrence}/check', [InboxDeskController::class, 'check'])->whereNumber('occurrence')->name('check');
    Route::post('{occurrence}/undo', [InboxDeskController::class, 'undo'])->whereNumber('occurrence')->name('undo');
    Route::post('round/start', [InboxDeskController::class, 'startRound'])->name('round.start');

    Route::middleware('admin')->group(function () {
        Route::get('setup', [InboxDeskSetupController::class, 'edit'])->name('setup');
        Route::put('setup', [InboxDeskSetupController::class, 'update'])->name('setup.update');
    });
});

/*
 * Tracking a competitor's public Instagram account and generating concepts
 * from the reels that outperform it. Connecting the paid Apify/Gemini/
 * Anthropic keys this depends on is a separate, admin-only Setup screen --
 * see the competitor-settings.* group in the admin block below.
 */
Route::middleware(['auth', 'module:competitors,view'])->group(function () {
    Route::get('competitors', [CompetitorAccountController::class, 'index'])->name('competitors.index');
    Route::post('competitors', [CompetitorAccountController::class, 'store'])
        ->middleware('module:competitors,create')->name('competitors.store');
    Route::get('competitors/{competitor}', [CompetitorAccountController::class, 'show'])->whereNumber('competitor')->name('competitors.show');
    Route::post('competitors/{competitor}/scrape', [CompetitorAccountController::class, 'scrape'])
        ->middleware('module:competitors,create')->name('competitors.scrape');
    Route::delete('competitors/{competitor}', [CompetitorAccountController::class, 'destroy'])
        ->middleware('module:competitors,delete')->name('competitors.destroy');
    // The competitor brain: what it has learned, its log, ask it. See CompetitorBrainController.
    Route::get('competitors/brain', [\App\Http\Controllers\CompetitorBrainController::class, 'show'])->name('competitors.brain');
    Route::post('competitors/brain/ask', [\App\Http\Controllers\CompetitorBrainController::class, 'ask'])->name('competitors.brain.ask');
    Route::post('competitors/brain/script', [\App\Http\Controllers\CompetitorBrainController::class, 'writeScript'])
        ->middleware('throttle:10,1')->name('competitors.brain.script');
    Route::post('competitors/brain/tidy', [\App\Http\Controllers\CompetitorBrainController::class, 'tidy'])
        ->middleware(['module:competitors,create', 'throttle:5,1'])->name('competitors.brain.tidy');
    Route::post('competitors/brain/notes/{note}/retire', [\App\Http\Controllers\CompetitorBrainController::class, 'retire'])
        ->middleware('module:competitors,create')->name('competitors.brain.retire');
    Route::post('competitors/{competitor}/learn', [\App\Http\Controllers\CompetitorBrainController::class, 'learn'])
        ->middleware('module:competitors,create')->name('competitors.learn');
    Route::post('competitor-reels/{reel}/analyze', [CompetitorAccountController::class, 'analyze'])
        ->middleware('module:competitors,create')->name('competitor-reels.analyze');
    Route::post('competitors/{competitor}/analyze', [CompetitorAccountController::class, 'analyzeTop'])
        ->middleware('module:competitors,create')->name('competitors.analyze');
    Route::post('competitor-reel-analyses/{analysis}/concepts', [CompetitorAccountController::class, 'generateConcepts'])
        ->middleware('module:competitors,create')->name('competitor-reel-analyses.generate-concepts');
});

// Staff-side inbox for the landing page's enquiry form. No `create`: the only
// thing that writes an enquiry is the public form.
Route::middleware(['auth', 'module:enquiries,view'])->group(function () {
    Route::get('enquiries', [EnquiryController::class, 'index'])->name('enquiries.index');
    Route::get('enquiries/{enquiry}', [EnquiryController::class, 'show'])->name('enquiries.show');
    Route::patch('enquiries/{enquiry}/handled', [EnquiryController::class, 'toggleHandled'])
        ->middleware('module:enquiries,edit')->name('enquiries.handled');
    Route::delete('enquiries/{enquiry}', [EnquiryController::class, 'destroy'])
        ->middleware('module:enquiries,delete')->name('enquiries.destroy');
});

Route::middleware(['auth', 'module:announcements,view'])->group(function () {
    Route::get('announcements', [AnnouncementController::class, 'index'])->name('announcements.index');
    Route::post('announcements', [AnnouncementController::class, 'store'])
        ->middleware('module:announcements,create')->name('announcements.store');
    Route::put('announcements/{announcement}', [AnnouncementController::class, 'update'])
        ->middleware('module:announcements,edit')->name('announcements.update');
    Route::delete('announcements/{announcement}', [AnnouncementController::class, 'destroy'])
        ->middleware('module:announcements,delete')->name('announcements.destroy');
});

/*
 * Everyone's hours. Your own timesheet is not here -- it is a default every
 * account has, under /my. Awarding points is `manage`, because handing out
 * points is a supervisor's act rather than a reader's.
 */
Route::middleware(['auth', 'module:timesheets,view'])->group(function () {
    Route::get('timesheets', [TimesheetAdminController::class, 'index'])->name('timesheets.index');
    // The Work Report: day / week / month of hours, videos, cancellations and shoots.
    Route::get('work-report', [\App\Http\Controllers\WorkReportController::class, 'index'])->name('work-report');
    Route::get('timesheets/{employee}', [TimesheetAdminController::class, 'show'])->name('timesheets.show');
    Route::post('timesheets/{employee}/points', [TimesheetAdminController::class, 'award'])
        ->middleware('module:timesheets,manage')->name('timesheets.award');
});

/*
 * Money in. recurring.catchup rides along because opening the invoice list is
 * what generates any recurring invoices that have fallen due -- see the
 * middleware for why it is not a scheduled job.
 */
/*
 * Effort against revenue, payment habits, and what needs attention right now.
 * One screen, three questions, and nothing recorded to answer them -- it reads
 * timesheets, invoices and payments that were already there.
 */
/*
 * Video Analysis: every Chakra Planner video by format, duration, edit timing,
 * performance and editor, with a records table and CSV (VideoAnalysis).
 */
Route::middleware(['auth', 'module:video-analysis,view'])->group(function () {
    Route::get('video-analysis', [\App\Http\Controllers\VideoAnalysisController::class, 'index'])->name('video-analysis.index');
    Route::get('video-analysis/export', [\App\Http\Controllers\VideoAnalysisController::class, 'export'])->name('video-analysis.export');
    Route::get('video-analysis/data', [\App\Http\Controllers\VideoAnalysisController::class, 'data'])->name('video-analysis.data');
});

Route::middleware(['auth', 'module:insights,view'])->group(function () {
    Route::get('insights', [InsightsController::class, 'index'])->name('insights.index');
});

/*
 * The Studio Map: every client as a building in a small 3D town, and the
 * actions the map can take on them (admin-only, like the page).
 * Plain `admin` rather than a module permission -- it shows money, shoots and
 * hours side by side, which no single module's permission covers.
 */
// Client health: one score per client, worst first. Uses money, so the
// controller allows admins and the accountant (User::canSeeMoney).
Route::middleware(['auth'])->get('client-health', [\App\Http\Controllers\ClientHealthController::class, 'index'])->name('client-health.index');

Route::middleware(['auth', 'admin'])->group(function () {
    // Website: visitor numbers for the public site, and the Team page's people.
    Route::get('website', [\App\Http\Controllers\WebsiteController::class, 'index'])->name('website.index');
    Route::post('website/team', [\App\Http\Controllers\WebsiteController::class, 'storeMember'])->name('website.team.store');
    Route::put('website/team/{member}', [\App\Http\Controllers\WebsiteController::class, 'updateMember'])->name('website.team.update');
    Route::post('website/team/{member}/toggle', [\App\Http\Controllers\WebsiteController::class, 'toggleMember'])->name('website.team.toggle');
    Route::post('website/team/{member}/move', [\App\Http\Controllers\WebsiteController::class, 'moveMember'])->name('website.team.move');
    Route::delete('website/team/{member}', [\App\Http\Controllers\WebsiteController::class, 'destroyMember'])->name('website.team.destroy');
    // Attendance for the whole team: approvals and marking present; holidays have their own page.
    Route::get('attendance/team', [\App\Http\Controllers\AttendanceController::class, 'team'])->name('attendance.team');
    Route::post('attendance/leave/{leave}/decide', [\App\Http\Controllers\AttendanceController::class, 'decide'])->name('attendance.leave.decide');
    Route::post('attendance/team/leave', [\App\Http\Controllers\AttendanceController::class, 'addLeave'])->name('attendance.leave.add');
    Route::get('holidays', [\App\Http\Controllers\HolidayController::class, 'index'])->name('holidays.index');
    Route::post('holidays', [\App\Http\Controllers\HolidayController::class, 'store'])->name('holidays.store');
    Route::delete('holidays/{holiday}', [\App\Http\Controllers\HolidayController::class, 'destroy'])->name('holidays.destroy');
    Route::post('attendance/team/{user}/mark', [\App\Http\Controllers\AttendanceController::class, 'mark'])->name('attendance.mark');
    // Money, on one screen: in, out, overdue, to come in, to pay. Admin only.
    Route::get('money', [\App\Http\Controllers\MoneyOverviewController::class, 'index'])->name('money.index');
    // Storage devices: drives, SSDs, cards, NAS -- health, free space, footage (StorageController).
    Route::controller(\App\Http\Controllers\StorageController::class)->prefix('storage')->name('storage.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('{device}', 'show')->whereNumber('device')->name('show');
        Route::put('{device}', 'update')->whereNumber('device')->name('update');
        Route::delete('{device}', 'destroy')->whereNumber('device')->name('destroy');
        Route::post('{device}/reading', 'reading')->whereNumber('device')->name('reading');
        Route::post('{device}/folders', 'storeFolder')->whereNumber('device')->name('folders.store');
        Route::delete('{device}/folders/{folder}', 'destroyFolder')->whereNumber('device')->name('folders.destroy');
    });
    // Sync all Instagram, as a queue (InstagramSyncQueue).
    Route::get('instagram-sync', [\App\Http\Controllers\InstagramSyncController::class, 'index'])->name('instagram-sync.index');
    Route::post('instagram-sync', [\App\Http\Controllers\InstagramSyncController::class, 'store'])->middleware('throttle:6,1')->name('instagram-sync.store');
    Route::get('instagram-sync/status', [\App\Http\Controllers\InstagramSyncController::class, 'status'])->name('instagram-sync.status');
    Route::get('studio-map', [StudioMapController::class, 'index'])->name('studio-map');
    Route::redirect('daily-checks', '/editor-updates');
    Route::get('studio-map/data', [StudioMapController::class, 'data'])->name('studio-map.data');

    // What the map can do. Client WhatsApp sends are preview-then-send; the
    // map always shows the preview and asks first. See StudioMapActionController.
    Route::prefix('studio-map/actions')->name('studio-map.actions.')->middleware('throttle:60,1')->group(function () {
        Route::post('assign-crew', [StudioMapActionController::class, 'assignCrew'])->name('assign-crew');
        Route::post('remove-crew', [StudioMapActionController::class, 'removeCrew'])->name('remove-crew');
        Route::post('create-shoot', [StudioMapActionController::class, 'createShoot'])->name('create-shoot');
        Route::post('create-todo', [StudioMapActionController::class, 'createTodo'])->name('create-todo');
        Route::post('place', [StudioMapActionController::class, 'place'])->name('place');
        Route::post('locate', [StudioMapActionController::class, 'locate'])->middleware('throttle:20,1')->name('locate');
        Route::post('preview', [StudioMapActionController::class, 'preview'])->name('preview');
        Route::post('send', [StudioMapActionController::class, 'send'])->middleware('throttle:10,1')->name('send');
    });
});
Route::middleware(['auth', 'module:invoices,view', 'recurring.catchup'])->group(function () {
    Route::get('invoices/quantity-variables/preview', [InvoiceController::class, 'previewQuantityVariables'])
        ->name('invoices.quantity-variables.preview');
    Route::get('invoices', [InvoiceController::class, 'index'])->name('invoices.index');
    Route::post('invoices/download-pdfs', [InvoiceController::class, 'downloadPdfs'])->name('invoices.download-pdfs');
    Route::get('invoices/export', [InvoiceController::class, 'export'])->name('invoices.export');

    /*
     * Declared before invoices/{invoice}: Laravel matches in declaration
     * order, so a literal path registered after the wildcard is never reached
     * -- /invoices/create would be read as a request to show invoice "create".
     */
    Route::middleware('module:invoices,create')->group(function () {
        Route::get('invoices/create', [InvoiceController::class, 'create'])->name('invoices.create');
        Route::post('invoices', [InvoiceController::class, 'store'])->name('invoices.store');
        Route::post('invoices/{invoice}/duplicate', [InvoiceController::class, 'duplicate'])->name('invoices.duplicate');
    });

    Route::get('invoices/{invoice}', [InvoiceController::class, 'show'])->name('invoices.show');
    Route::get('invoices/{invoice}/pdf', [InvoiceController::class, 'pdf'])->name('invoices.pdf');
    Route::get('invoices/{invoice}/preview', [InvoiceController::class, 'preview'])->name('invoices.preview');

    Route::middleware('module:invoices,edit')->group(function () {
        Route::get('invoices/{invoice}/edit', [InvoiceController::class, 'edit'])->name('invoices.edit');
        Route::put('invoices/{invoice}', [InvoiceController::class, 'update'])->name('invoices.update');
        Route::patch('invoices/{invoice}', [InvoiceController::class, 'update']);
        Route::post('invoices/{invoice}/payments', [PaymentController::class, 'store'])->name('payments.store');
        Route::delete('payments/{payment}', [PaymentController::class, 'destroy'])->name('payments.destroy');
    });

    // Approving is its own ability: whoever raises an invoice should not
    // necessarily be the one who signs it off.
    Route::post('invoices/{invoice}/approve', [InvoiceController::class, 'approve'])
        ->middleware('module:invoices,approve')->name('invoices.approve');

    // Handing the invoice to the client over WhatsApp sits behind the same
    // `approve` ability as approving itself -- the two are one motion for a
    // recurring invoice (see the show page), not separate permissions to
    // grant.
    Route::post('invoices/{invoice}/send-whatsapp', [InvoiceController::class, 'sendWhatsapp'])
        ->middleware('module:invoices,approve')->name('invoices.send-whatsapp');

    Route::middleware('module:invoices,delete')->group(function () {
        Route::delete('invoices/{invoice}', [InvoiceController::class, 'destroy'])->name('invoices.destroy');
        Route::delete('invoices/{invoice}/discard', [InvoiceController::class, 'discard'])->name('invoices.discard');
    });

    // Standing arrangements rather than one-off bills, so `manage`.
    Route::middleware('module:invoices,manage')->group(function () {
        Route::resource('recurring', RecurringInvoiceController::class)->except('show');
        Route::patch('recurring/{recurring}/toggle', [RecurringInvoiceController::class, 'toggle'])->name('recurring.toggle');
    });
});

/*
 * What a client is quoted before any work is booked -- internal-only, no
 * public link (see App\Models\Quotation). Accepted ones convert into a real
 * Invoice via QuotationController::convert().
 */
Route::middleware(['auth', 'module:quotations,view'])->group(function () {
    Route::get('quotations', [QuotationController::class, 'index'])->name('quotations.index');

    /*
     * Declared before quotations/{quotation}: Laravel matches in declaration
     * order, so a literal path registered after the wildcard is never
     * reached -- /quotations/create would be read as a request to show
     * quotation "create".
     */
    Route::middleware('module:quotations,create')->group(function () {
        Route::get('quotations/create', [QuotationController::class, 'create'])->name('quotations.create');
        Route::post('quotations', [QuotationController::class, 'store'])->name('quotations.store');
    });

    Route::get('quotations/{quotation}', [QuotationController::class, 'show'])->name('quotations.show');
    Route::get('quotations/{quotation}/pdf', [QuotationController::class, 'pdf'])->name('quotations.pdf');
    Route::get('quotations/{quotation}/preview', [QuotationController::class, 'preview'])->name('quotations.preview');

    Route::middleware('module:quotations,edit')->group(function () {
        Route::get('quotations/{quotation}/edit', [QuotationController::class, 'edit'])->name('quotations.edit');
        Route::put('quotations/{quotation}', [QuotationController::class, 'update'])->name('quotations.update');
        Route::patch('quotations/{quotation}', [QuotationController::class, 'update']);
    });

    // Accept/reject/convert sit behind the same `approve` ability as
    // Invoices' own approve -- deciding a quotation's fate, and turning it
    // into billing, is not necessarily the job of whoever drafted it.
    Route::middleware('module:quotations,approve')->group(function () {
        Route::post('quotations/{quotation}/accept', [QuotationController::class, 'accept'])->name('quotations.accept');
        Route::post('quotations/{quotation}/reject', [QuotationController::class, 'reject'])->name('quotations.reject');
        Route::post('quotations/{quotation}/convert', [QuotationController::class, 'convert'])->name('quotations.convert');

        // Same ability as accept/reject/convert -- handing a quotation to
        // the client is part of deciding its fate, not drafting it.
        Route::post('quotations/{quotation}/send-whatsapp', [QuotationController::class, 'sendWhatsapp'])
            ->name('quotations.send-whatsapp');
    });

    Route::delete('quotations/{quotation}', [QuotationController::class, 'destroy'])
        ->middleware('module:quotations,delete')->name('quotations.destroy');
});

/*
 * Proposals: the designed document sent before anything is quoted, with its
 * section editor and the share link clients comment on (p/{token} above).
 */
Route::middleware(['auth', 'module:proposals,view'])->group(function () {
    Route::get('proposals', [ProposalController::class, 'index'])->name('proposals.index');

    // Before proposals/{proposal}, for the same declaration-order reason as
    // quotations/create.
    Route::middleware('module:proposals,create')->group(function () {
        Route::get('proposals/create', [ProposalController::class, 'create'])->name('proposals.create');
        Route::post('proposals', [ProposalController::class, 'store'])->name('proposals.store');
        Route::post('proposals/{proposal}/duplicate', [ProposalController::class, 'duplicate'])->name('proposals.duplicate');
    });

    Route::get('proposals/{proposal}', [ProposalController::class, 'show'])->name('proposals.show');
    Route::get('proposals/{proposal}/pdf', [ProposalController::class, 'pdf'])->name('proposals.pdf');
    Route::get('proposals/{proposal}/deck', [ProposalController::class, 'deck'])->name('proposals.deck');

    Route::middleware('module:proposals,edit')->group(function () {
        Route::get('proposals/{proposal}/edit', [ProposalController::class, 'edit'])->name('proposals.edit');
        Route::put('proposals/{proposal}', [ProposalController::class, 'update'])->name('proposals.update');
        Route::patch('proposals/{proposal}/status', [ProposalController::class, 'updateStatus'])->name('proposals.status');
        Route::post('proposals/{proposal}/link', [ProposalController::class, 'issueLink'])->name('proposals.link');
        Route::post('proposals/{proposal}/videos', [ProposalController::class, 'storeVideo'])
            ->middleware('throttle:20,1')->name('proposals.videos.store');
        Route::delete('proposals/{proposal}/link', [ProposalController::class, 'revokeLink'])->name('proposals.link.revoke');
        // Same ability as the link itself -- sending it is handing it out.
        Route::post('proposals/{proposal}/send-whatsapp', [ProposalController::class, 'sendWhatsapp'])
            ->middleware('throttle:10,1')->name('proposals.send-whatsapp');
    });

    Route::middleware('module:proposals,comment')->group(function () {
        Route::post('proposals/{proposal}/comments', [ProposalCommentController::class, 'store'])->name('proposals.comments.store');
        Route::post('proposals/{proposal}/comments/{comment}/resolve', [ProposalCommentController::class, 'resolve'])->name('proposals.comments.resolve');
        Route::delete('proposals/{proposal}/comments/{comment}/resolve', [ProposalCommentController::class, 'reopen'])->name('proposals.comments.reopen');
    });

    Route::delete('proposals/{proposal}', [ProposalController::class, 'destroy'])
        ->middleware('module:proposals,delete')->name('proposals.destroy');
});

/*
 * Money out, minus payroll. Salaries is a separate module because it is the
 * only screen here that tells you what a colleague earns.
 */
/*
 * Money the studio carried for a client and wants back. Its own module rather
 * than part of Expenses below, because it is the opposite kind of number: an
 * advance is owed TO the studio, and counting it as outflow would misstate the
 * one screen that exists to state outflow correctly.
 */
Route::middleware(['auth', 'module:client-advances,view'])->group(function () {
    Route::get('client-advances', [ClientAdvanceController::class, 'index'])->name('client-advances.index');
    Route::get('client-advances/{clientAdvance}/receipt', [ClientAdvanceController::class, 'receipt'])
        ->name('client-advances.receipt');

    Route::middleware('module:client-advances,create')->group(function () {
        Route::get('client-advances/create', [ClientAdvanceController::class, 'create'])->name('client-advances.create');
        Route::post('client-advances', [ClientAdvanceController::class, 'store'])->name('client-advances.store');
    });

    // Marking recovered is `edit`: it changes a record's state, it does not
    // create one -- the same reading Expenses applies to paying.
    Route::middleware('module:client-advances,edit')->group(function () {
        Route::get('client-advances/{clientAdvance}/edit', [ClientAdvanceController::class, 'edit'])->name('client-advances.edit');
        Route::put('client-advances/{clientAdvance}', [ClientAdvanceController::class, 'update'])->name('client-advances.update');
        Route::post('client-advances/{clientAdvance}/recovered', [ClientAdvanceController::class, 'markRecovered'])->name('client-advances.recovered');
        Route::delete('client-advances/{clientAdvance}/recovered', [ClientAdvanceController::class, 'undoRecovered'])->name('client-advances.recovered.undo');
    });

    Route::delete('client-advances/{clientAdvance}', [ClientAdvanceController::class, 'destroy'])
        ->middleware('module:client-advances,delete')->name('client-advances.destroy');
});

Route::middleware(['auth', 'module:expenses,view'])->group(function () {
    // Combined month overview.
    Route::get('expenses', [ExpenseController::class, 'index'])->name('expenses.index');
    // Retired: each type now manages itself in its own module.
    Route::redirect('expenses/manage', 'expenses')->name('expenses.manage');

    Route::get('emi', [EmiController::class, 'index'])->name('emi.index');
    Route::get('bills', [BillController::class, 'index'])->name('bills.index');
    Route::get('other', [OtherExpenseController::class, 'index'])->name('other.index');

    // Paying is `edit`: it changes a record's state rather than creating one.
    Route::middleware('module:expenses,edit')->group(function () {
        Route::post('expenses/pay-all', [ExpenseController::class, 'payAll'])->name('expenses.pay-all');
        Route::post('expenses/{expense}/pay', [ExpenseController::class, 'pay'])->name('expenses.pay');
        Route::post('emi/{emi}/pay', [EmiController::class, 'pay'])->name('emi.pay');
        Route::put('emi/{emi}', [EmiController::class, 'update'])->name('emi.update');
        Route::put('emi/accounts/{account}', [EmiController::class, 'updateAccount'])->name('emi.accounts.update');
        Route::post('bills/{bill}/pay', [BillController::class, 'pay'])->name('bills.pay');
        Route::put('bills/{bill}', [BillController::class, 'update'])->name('bills.update');
        Route::put('other/{other}', [OtherExpenseController::class, 'update'])->name('other.update');
    });

    Route::middleware('module:expenses,create')->group(function () {
        Route::post('emi', [EmiController::class, 'store'])->name('emi.store');
        Route::post('emi/accounts', [EmiController::class, 'storeAccount'])->name('emi.accounts.store');
        Route::post('bills', [BillController::class, 'store'])->name('bills.store');
        Route::post('other', [OtherExpenseController::class, 'store'])->name('other.store');
    });

    Route::middleware('module:expenses,delete')->group(function () {
        Route::delete('emi/{emi}', [EmiController::class, 'destroy'])->name('emi.destroy');
        Route::delete('emi/accounts/{account}', [EmiController::class, 'destroyAccount'])->name('emi.accounts.destroy');
        Route::delete('bills/{bill}', [BillController::class, 'destroy'])->name('bills.destroy');
        Route::delete('other/{other}', [OtherExpenseController::class, 'destroy'])->name('other.destroy');
    });
});

Route::middleware(['auth', 'module:salaries,view'])->group(function () {
    Route::get('salaries', [SalaryController::class, 'index'])->name('salaries.index');
    Route::get('salaries/{salary}', [SalaryController::class, 'show'])->name('salaries.show');
    Route::get('salaries/{salary}/payslip/{period}', [SalaryController::class, 'payslip'])->name('salaries.payslip');

    Route::post('salaries', [SalaryController::class, 'store'])
        ->middleware('module:salaries,create')->name('salaries.store');

    Route::middleware('module:salaries,edit')->group(function () {
        Route::post('salaries/pay-all', [SalaryController::class, 'payAll'])->name('salaries.pay-all');
        Route::post('salaries/{salary}/pay', [SalaryController::class, 'pay'])->name('salaries.pay');
        Route::put('salaries/{salary}', [SalaryController::class, 'update'])->name('salaries.update');
        Route::post('salaries/{salary}/hike', [SalaryController::class, 'hike'])->name('salaries.hike');
    });

    Route::delete('salaries/{salary}', [SalaryController::class, 'destroy'])
        ->middleware('module:salaries,delete')->name('salaries.destroy');
});

/*
 * Chakra App Studio: client-built software Chakra maintains -- backups and
 * the AMC licensing that keeps it running. See routes/saas-api.php for the
 * bearer-token endpoints the software itself calls; everything here is the
 * session-authenticated admin side.
 */
Route::middleware(['auth', 'module:saas-products,view'])->group(function () {
    Route::get('saas-products', [SaasProductController::class, 'index'])->name('saas-products.index');
    Route::get('saas-products/{saasProduct}', [SaasProductController::class, 'show'])->name('saas-products.show');
    Route::get('saas-products/{saasProduct}/backups/{backup}/download', [SaasProductController::class, 'downloadBackup'])
        ->name('saas-products.backups.download');

    Route::post('saas-products', [SaasProductController::class, 'store'])
        ->middleware('module:saas-products,create')->name('saas-products.store');

    Route::delete('saas-products/{saasProduct}', [SaasProductController::class, 'destroy'])
        ->middleware('module:saas-products,delete')->name('saas-products.destroy');

    // Suspending, reinstating and setting up billing are `manage`: this is
    // the lever a client's continued access literally depends on, not
    // ordinary record-keeping.
    Route::middleware('module:saas-products,manage')->group(function () {
        Route::post('saas-products/{saasProduct}/suspend', [SaasProductController::class, 'suspend'])->name('saas-products.suspend');
        Route::post('saas-products/{saasProduct}/reinstate', [SaasProductController::class, 'reinstate'])->name('saas-products.reinstate');
        Route::post('saas-products/{saasProduct}/setup-amc', [SaasProductController::class, 'setupAmc'])->name('saas-products.setup-amc');
        Route::post('saas-products/{saasProduct}/reissue-token', [SaasProductController::class, 'reissueToken'])->name('saas-products.reissue-token');

        /*
         * The SaaS API reference, live. Reached from the Developer space's
         * APIs tab, but gated by SaaS Products like before -- it is that
         * module's API, and its tokens are that module's.
         */
        Route::get('developer/saas-api', [DeveloperController::class, 'saasApi'])->name('developer.saas-api');
        Route::get('developer/openapi.json', [DeveloperController::class, 'openapi'])->name('developer.openapi');
    });
});

/*
 * The Developer space: connecting Claude (or any MCP client) to the portal,
 * tokens, every tool with its rules, the call log, and the other APIs.
 * Its own module so it can be granted without SaaS Products.
 */
Route::middleware(['auth', 'module:developer,view'])->group(function () {
    Route::get('developer', [DeveloperController::class, 'index'])->name('developer.index');
    // Per-person MCP limits. Admins only: this is what reins in everyone
    // else, so a granted Developer viewer cannot loosen their own.
    Route::put('developer/limits/{user}', [DeveloperController::class, 'updateLimits'])
        ->middleware('admin')->name('developer.limits.update');
});

/*
 * WhatsApp CRM: contacts, quick replies and campaigns. Separate from the
 * admin-only `/whatsapp` credentials screen further down (WhatsappSettingController)
 * -- that screen holds the Meta app secret, this is day-to-day work a
 * producer can be granted without being made an admin of the studio.
 */
Route::middleware(['auth', 'module:whatsapp-crm,view'])->prefix('whatsapp-crm')->name('whatsapp-crm.')->group(function () {
    Route::get('/', [WhatsappCrmDashboardController::class, 'index'])->name('index');

    // What actually went out today, across campaigns and every automated
    // alert -- see App\Support\WhatsappActivity's own doc block for why
    // this is separate from the raw webhook log under Settings -> WhatsApp.
    Route::get('activity', [WhatsappActivityController::class, 'index'])->name('activity.index');

    Route::resource('phonebooks', WhatsappPhonebookController::class)->except('show')
        ->middlewareFor('store', 'module:whatsapp-crm,create')
        ->middlewareFor('update', 'module:whatsapp-crm,edit')
        ->middlewareFor('destroy', 'module:whatsapp-crm,delete');

    Route::resource('contacts', WhatsappContactController::class)
        ->middlewareFor('store', 'module:whatsapp-crm,create')
        ->middlewareFor('update', 'module:whatsapp-crm,edit')
        ->middlewareFor('destroy', 'module:whatsapp-crm,delete');

    // "contacts-import", not "contacts/import" -- a sibling path rather than
    // a child of the resource, so it never has to fight the {contact}
    // wildcard for GET/POST contacts/{contact}.
    Route::get('contacts-import', [WhatsappContactController::class, 'importForm'])->name('contacts.import.form');
    Route::post('contacts-import', [WhatsappContactController::class, 'import'])
        ->middleware('module:whatsapp-crm,create')->name('contacts.import');

    Route::resource('quick-replies', WhatsappQuickReplyController::class)->except('show')
        ->middlewareFor('store', 'module:whatsapp-crm,create')
        ->middlewareFor('update', 'module:whatsapp-crm,edit')
        ->middlewareFor('destroy', 'module:whatsapp-crm,delete');

    // index/refresh are read-only (Meta owns the templates) -- "refresh" only
    // busts the cache and re-reads, it does not write anything, so it stays
    // behind the group's own `view` gate rather than a separate ability.
    // create/store submit a new template to Meta, so those get the same
    // `create` ability every other "add one of these" route in this group uses.
    Route::get('templates', [WhatsappTemplateController::class, 'index'])->name('templates.index');
    Route::post('templates/refresh', [WhatsappTemplateController::class, 'refresh'])->name('templates.refresh');
    Route::get('templates/create', [WhatsappTemplateController::class, 'create'])
        ->middleware('module:whatsapp-crm,create')->name('templates.create');
    Route::post('templates', [WhatsappTemplateController::class, 'store'])
        ->middleware('module:whatsapp-crm,create')->name('templates.store');

    // No edit/update -- a campaign with logs under it is not rewritten, only
    // created, cancelled and (via send-now) re-triggered. destroy stays
    // behind `delete` like every other resource here, even though it only
    // ever removes a campaign that never sent anything (see
    // WhatsappCampaignController::destroy()).
    Route::resource('campaigns', WhatsappCampaignController::class)->except(['edit', 'update'])
        ->middlewareFor('store', 'module:whatsapp-crm,create')
        ->middlewareFor('destroy', 'module:whatsapp-crm,delete');

    Route::get('campaigns/{campaign}/progress', [WhatsappCampaignController::class, 'progress'])->name('campaigns.progress');
    Route::post('campaigns/{campaign}/send-now', [WhatsappCampaignController::class, 'sendNow'])
        ->middleware('module:whatsapp-crm,edit')->name('campaigns.send-now');
    Route::post('campaigns/{campaign}/cancel', [WhatsappCampaignController::class, 'cancel'])
        ->middleware('module:whatsapp-crm,edit')->name('campaigns.cancel');

    /*
     * The 2-way inbox. index/show/messages stay behind the group's own `view`
     * gate only -- reading a thread is not a different ability from seeing
     * the module at all. Everything that changes a conversation (reply,
     * assign, labels) needs `edit`; notes follow the same store->create,
     * destroy->delete split every other resource in this group uses.
     */
    Route::get('inbox', [WhatsappInboxController::class, 'index'])->name('inbox.index');
    Route::get('inbox/{conversation}', [WhatsappInboxController::class, 'show'])->name('inbox.show');
    Route::get('inbox/{conversation}/messages', [WhatsappInboxController::class, 'messages'])->name('inbox.messages');
    Route::get('inbox/{conversation}/media/{event}', [WhatsappInboxController::class, 'media'])->name('inbox.media');
    Route::post('inbox/{conversation}/reply', [WhatsappInboxController::class, 'reply'])
        ->middleware('module:whatsapp-crm,edit')->name('inbox.reply');
    Route::post('inbox/{conversation}/template', [WhatsappInboxController::class, 'sendTemplate'])
        ->middleware(['module:whatsapp-crm,edit', 'throttle:20,1'])->name('inbox.template');
    Route::post('inbox/{conversation}/read', [WhatsappInboxController::class, 'markRead'])->name('inbox.read');
    Route::post('inbox/{conversation}/assign', [WhatsappInboxController::class, 'assign'])
        ->middleware('module:whatsapp-crm,edit')->name('inbox.assign');
    Route::post('inbox/{conversation}/contact', [WhatsappInboxController::class, 'updateContact'])
        ->middleware('module:whatsapp-crm,edit')->name('inbox.contact.update');
    Route::post('inbox/{conversation}/notes', [WhatsappConversationNoteController::class, 'store'])
        ->middleware('module:whatsapp-crm,create')->name('inbox.notes.store');
    Route::delete('inbox/{conversation}/notes/{note}', [WhatsappConversationNoteController::class, 'destroy'])
        ->middleware('module:whatsapp-crm,delete')->name('inbox.notes.destroy');
    Route::post('inbox/{conversation}/labels/{label}', [WhatsappInboxController::class, 'attachLabel'])
        ->middleware('module:whatsapp-crm,edit')->name('inbox.labels.attach');
    Route::delete('inbox/{conversation}/labels/{label}', [WhatsappInboxController::class, 'detachLabel'])
        ->middleware('module:whatsapp-crm,edit')->name('inbox.labels.detach');

    /*
     * Automations: the visual flow builder (Task 10). No `show` -- a flow has
     * nothing worth a read-only detail page beyond what index's row and the
     * builder itself already carry, the same reasoning quick-replies and
     * phonebooks above already settled on.
     */
    Route::resource('flows', WhatsappFlowController::class)->except('show')
        ->middlewareFor('store', 'module:whatsapp-crm,create')
        ->middlewareFor('update', 'module:whatsapp-crm,edit')
        ->middlewareFor('destroy', 'module:whatsapp-crm,delete');
    Route::post('flows/{flow}/activate', [WhatsappFlowController::class, 'activate'])
        ->middleware('module:whatsapp-crm,edit')->name('flows.activate');
    Route::post('flows/{flow}/deactivate', [WhatsappFlowController::class, 'deactivate'])
        ->middleware('module:whatsapp-crm,edit')->name('flows.deactivate');

    // Read-only, operator-facing "why did this contact get stuck" screen --
    // stays behind the group's own `view` gate only, like inbox index/show.
    Route::get('flow-sessions', [WhatsappFlowSessionController::class, 'index'])->name('flow-sessions.index');
    Route::get('flow-sessions/{flowSession}', [WhatsappFlowSessionController::class, 'show'])->name('flow-sessions.show');
});

/*
 * Everything below is admin-only. The guard sits on the group so a new admin
 * route is protected by default rather than by remembering to add it.
 *
 * instagram.catchup rides along here for the same reason recurring.catchup
 * does: the dashboard is the one screen every admin hits first each day,
 * and it is also where PortfolioSuggestions::best() (a synced-but-unadded
 * video "worth adding") is shown -- that suggestion is only as fresh as the
 * last sync, so the catch-up needs to run before the dashboard reads it,
 * not after.
 */
Route::middleware(['auth', 'admin', 'recurring.catchup', 'recognitions.catchup', 'scheduled-flows.catchup'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // "My ventures" on the dashboard -- see VentureBoardController.
    Route::get('dashboard/ventures', [\App\Http\Controllers\VentureBoardController::class, 'data'])->name('ventures.data');
    Route::get('dashboard/ventures/all', [\App\Http\Controllers\VentureBoardController::class, 'ventures'])->name('ventures.all');
    Route::put('dashboard/ventures', [\App\Http\Controllers\VentureBoardController::class, 'choose'])->name('ventures.choose');
    Route::put('dashboard/ventures/settings', [\App\Http\Controllers\VentureBoardController::class, 'settings'])->name('ventures.settings');
    Route::post('dashboard/ventures/refresh', [\App\Http\Controllers\VentureBoardController::class, 'refresh'])->name('ventures.refresh');
    Route::post('dashboard/ventures/test', [\App\Http\Controllers\VentureBoardController::class, 'test'])->name('ventures.test');

    // JSON endpoints behind the invoice form's client modal. Both POST: a
    // JSON body carries no _method field for Laravel to spoof PUT from.
    // These stay admin-only -- they exist for the invoice form, which is.
    Route::post('clients/quick', [ClientController::class, 'quickStore'])->name('clients.quick-store');
    Route::post('clients/{client}/quick', [ClientController::class, 'quickUpdate'])->name('clients.quick-update');

    Route::get('settings', [SettingsController::class, 'edit'])->name('settings.edit');
    Route::put('settings', [SettingsController::class, 'update'])->name('settings.update');

    /*
     * The WhatsApp connection. Admin-only rather than a permission module: the
     * app secret on this screen can send messages as the studio, and connecting
     * the studio's own Meta app is not work that gets delegated in pieces.
     *
     * The endpoint Meta actually calls is in routes/webhooks.php, deliberately
     * outside every auth group -- this is only where a human configures it.
     */
    Route::get('whatsapp', [WhatsappSettingController::class, 'edit'])->name('whatsapp.edit');
    Route::put('whatsapp', [WhatsappSettingController::class, 'update'])->name('whatsapp.update');
    Route::post('whatsapp/rotate-token', [WhatsappSettingController::class, 'rotate'])->name('whatsapp.rotate');

    // WhatsApp automations: on/off, recipients and wording for each alert
    // the portal sends by itself, plus the log of what they did.
    Route::get('whatsapp-automations', [\App\Http\Controllers\WhatsappAutomationController::class, 'index'])->name('whatsapp-automations.index');
    Route::put('whatsapp-automations/{key}', [\App\Http\Controllers\WhatsappAutomationController::class, 'update'])->name('whatsapp-automations.update');
    Route::post('whatsapp-automations/{key}/test', [\App\Http\Controllers\WhatsappAutomationController::class, 'test'])
        ->middleware('throttle:10,1')->name('whatsapp-automations.test');

    /*
     * The brand brief question list. Admin-only alongside Settings: adding a
     * question changes what every client of the studio is asked, which is not
     * per-client work and is not delegated a piece at a time.
     */
    Route::get('instagram-settings', [InstagramSettingController::class, 'edit'])->name('instagram-settings.edit');
    Route::put('instagram-settings', [InstagramSettingController::class, 'update'])->name('instagram-settings.update');
    Route::post('instagram-settings/rotate-token', [InstagramSettingController::class, 'rotate'])->name('instagram-settings.rotate');

    /*
     * The Notion integration. Admin-only, same reasoning as WhatsApp/
     * Instagram above: this one token reads the studio's entire
     * content-planning and shoot-scheduling pipeline.
     */
    Route::get('notion', [NotionSettingController::class, 'edit'])->name('notion.edit');
    Route::put('notion', [NotionSettingController::class, 'update'])->name('notion.update');
    Route::post('notion/recheck', [NotionSettingController::class, 'recheck'])->name('notion.recheck');

    /*
     * Google Drive (the studio's Google One account), where client brand kits live.
     * Admin-only: the sign-in it stores can read and write that whole Drive.
     */
    Route::get('google-drive', [\App\Http\Controllers\GoogleDriveSettingController::class, 'edit'])->name('google-drive.edit');
    Route::put('google-drive', [\App\Http\Controllers\GoogleDriveSettingController::class, 'update'])->name('google-drive.update');
    Route::post('google-drive/connect', [\App\Http\Controllers\GoogleDriveSettingController::class, 'connect'])->name('google-drive.connect');
    Route::get('google-drive/callback', [\App\Http\Controllers\GoogleDriveSettingController::class, 'callback'])->name('google-drive.callback');
    Route::post('google-drive/disconnect', [\App\Http\Controllers\GoogleDriveSettingController::class, 'disconnect'])->name('google-drive.disconnect');

    /*
     * The WhatsApp assistant's Anthropic key. Admin-only, and the sharpest
     * case of the same reasoning as Notion and WhatsApp above: this key turns
     * on something that answers whoever is holding an admin's phone, reading
     * across every client's money.
     */
    Route::get('assistant', [AiSettingController::class, 'edit'])->name('ai.edit');
    Route::put('assistant', [AiSettingController::class, 'update'])->name('ai.update');
    Route::delete('assistant/key', [AiSettingController::class, 'forget'])->name('ai.forget');
    Route::put('assistant/gemini', [AiSettingController::class, 'gemini'])->name('ai.gemini');
    Route::put('assistant/gemini-limit', [AiSettingController::class, 'geminiCap'])->name('ai.gemini-cap');
    Route::put('assistant/public-reels', [AiSettingController::class, 'metaDiscovery'])->name('ai.meta-discovery');
    /*
     * The Firebase push connection. Admin-only, same reasoning again: the
     * service account here can send a push as the studio to every device.
     */
    Route::get('push', [PushSettingController::class, 'edit'])->name('push.edit');
    Route::put('push', [PushSettingController::class, 'update'])->name('push.update');
    Route::post('push/test', [PushSettingController::class, 'test'])->name('push.test');
    Route::put('push/apns', [PushSettingController::class, 'updateApns'])->name('push.apns');
    Route::post('push/apns/test', [PushSettingController::class, 'testApns'])->name('push.apns.test');

    /*
     * The competitor-analysis pipeline's three paid API keys (Apify, Gemini,
     * Anthropic). Admin-only, same reasoning again -- every key here has a
     * real per-use cost.
     */
    Route::get('competitor-settings', [CompetitorSettingController::class, 'edit'])->name('competitor-settings.edit');
    Route::put('competitor-settings', [CompetitorSettingController::class, 'update'])->name('competitor-settings.update');
    Route::post('competitor-settings/test', [CompetitorSettingController::class, 'test'])->name('competitor-settings.test');

    /*
     * Which Notion venture belongs to which account, and each account's
     * monthly target. Admin-only alongside the other Setup screens: this
     * decides whose numbers are whose on the Content Dashboard.
     */
    Route::get('content-accounts', [ContentAccountController::class, 'edit'])->name('content-accounts.edit');
    Route::put('content-accounts', [ContentAccountController::class, 'update'])->name('content-accounts.update');
    Route::post('content-accounts', [ContentAccountController::class, 'store'])->name('content-accounts.store');
    Route::delete('content-accounts/{contentAccount}', [ContentAccountController::class, 'destroy'])->name('content-accounts.destroy');
    Route::post('content-accounts/auto-map-shoots', [ContentAccountController::class, 'autoMapShoots'])->name('content-accounts.auto-map-shoots');
    // The Notion ↔ Clients screen's instant actions (each returns the fresh state).
    Route::post('content-accounts/connect-venture', [ContentAccountController::class, 'connectVenture'])->name('content-accounts.connect-venture');
    Route::post('content-accounts/create-and-connect', [ContentAccountController::class, 'createAndConnect'])->name('content-accounts.create-and-connect');
    Route::post('content-accounts/ignore', [ContentAccountController::class, 'ignore'])->name('content-accounts.ignore');
    Route::patch('content-accounts/{contentAccount}/quick', [ContentAccountController::class, 'quickUpdate'])->name('content-accounts.quick-update');
    Route::post('content-accounts/connect-shoot-client', [ContentAccountController::class, 'connectShootClient'])->name('content-accounts.connect-shoot-client');

    Route::get('brief-questions', [BriefQuestionController::class, 'index'])->name('brief-questions.index');
    Route::post('brief-questions', [BriefQuestionController::class, 'store'])->name('brief-questions.store');
    Route::put('brief-questions/{briefQuestion}', [BriefQuestionController::class, 'update'])->name('brief-questions.update');
    Route::delete('brief-questions/{briefQuestion}', [BriefQuestionController::class, 'destroy'])->name('brief-questions.destroy');
    Route::post('brief-questions/{briefQuestion}/restore', [BriefQuestionController::class, 'restore'])->name('brief-questions.restore');

    Route::get('invoice-template', [InvoiceTemplateController::class, 'edit'])->name('invoice-template.edit');
    Route::put('invoice-template', [InvoiceTemplateController::class, 'update'])->name('invoice-template.update');
    Route::post('invoice-template/preview', [InvoiceTemplateController::class, 'preview'])->name('invoice-template.preview');
    Route::post('invoice-template/generate-html', [InvoiceTemplateController::class, 'generateHtml'])->name('invoice-template.generate-html');
    Route::post('invoice-template/reset', [InvoiceTemplateController::class, 'reset'])->name('invoice-template.reset');

    /*
     * Output against hours, and the timesheet rows that make a rate a lie.
     * Admin only and deliberately not module-gated: this is the screen that
     * ranks people against each other, and who sees it is the owner's call to
     * make on purpose rather than by ticking a permission box.
     */
    // Merged into Editor Updates as its Output tab; the old address still works.
    Route::get('editor-updates/output', [EditorOutputController::class, 'index'])->name('editors.index');
    Route::redirect('editors', '/editor-updates/output');

    /*
     * Videos published per client account per month, against target.
     * Read-only over the local Notion cache -- the POST refreshes that
     * cache, it does not write to Notion.
     */
    Route::get('content-dashboard', [ContentDashboardController::class, 'index'])->name('content-dashboard.index');
    Route::post('content-dashboard/refresh', [ContentDashboardController::class, 'refresh'])->name('content-dashboard.refresh');
    // Backs the shrinkable "Reel Planner — Today" widget on the studio
    // Dashboard -- its own fetch() call, not baked into DashboardController::index().
    Route::get('content-dashboard/reel-today', [ContentDashboardController::class, 'todayReelBoard'])->name('content-dashboard.reel-today');
    // Before {contentAccount}, or "duplicates" binds as an account id.
    Route::get('content-dashboard/duplicates', [ContentDashboardController::class, 'duplicates'])->name('content-dashboard.duplicates');
    Route::get('content-dashboard/{contentAccount}', [ContentDashboardController::class, 'show'])->name('content-dashboard.show');
    Route::post('content-dashboard/{contentAccount}/items/{contentItem}/nudge', [ContentDashboardController::class, 'nudge'])->name('content-dashboard.nudge');
    Route::patch('content-items/{contentItem}/assign', [ContentItemAssignmentController::class, 'update'])->name('content-items.assign');

    /*
     * Who has how much on their plate right now -- see WorkloadController's
     * own doc block for why this sits admin-only alongside Editor Output
     * rather than behind a permission module.
     */
    Route::get('workload', [WorkloadController::class, 'index'])->name('workload.index');

    Route::resource('users', UserController::class);
    Route::put('users/{user}/password', [UserController::class, 'updatePassword'])->name('users.password');
});

require __DIR__.'/auth.php';

/*
 * OAuth for the MCP server (see McpOAuthController), for apps that cannot
 * take a pasted token: claude.ai's "Add custom connector", Claude Desktop
 * connectors. Discovery and the two machine-to-machine POSTs are public and
 * CSRF-exempt -- the apps call them server-side -- and throttled. The
 * consent screen is behind `auth`, so signing in comes first.
 */
Route::middleware('throttle:60,1')->group(function () {
    Route::get('.well-known/oauth-protected-resource', [McpOAuthController::class, 'protectedResource'])
        ->name('mcp.oauth.protected-resource');
    Route::get('.well-known/oauth-protected-resource/mcp', [McpOAuthController::class, 'protectedResource']);
    Route::get('.well-known/oauth-authorization-server', [McpOAuthController::class, 'authorizationServer'])
        ->name('mcp.oauth.metadata');
    Route::get('.well-known/oauth-authorization-server/mcp', [McpOAuthController::class, 'authorizationServer']);

    Route::withoutMiddleware(ValidateCsrfToken::class)->group(function () {
        Route::post('oauth/register', [McpOAuthController::class, 'register'])
            ->middleware('throttle:10,1')->name('mcp.oauth.register');
        Route::post('oauth/token', [McpOAuthController::class, 'token'])->name('mcp.oauth.token');
    });
});

Route::middleware('auth')->group(function () {
    Route::get('oauth/authorize', [McpOAuthController::class, 'authorize'])->name('mcp.oauth.authorize');
    Route::post('oauth/authorize', [McpOAuthController::class, 'decide'])->name('mcp.oauth.decide');
});
