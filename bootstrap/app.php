<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        /*
         * The MCP endpoint, registered by hand so it inherits no middleware
         * group at all. Everything it needs is named here and nothing else
         * applies -- in particular no session and no CSRF, which are meaningless
         * to a command-line client and would be a liability if a browser ever
         * reached this route holding a cookie.
         */
        then: function (): void {
            Route::middleware([
                'throttle:mcp',
                \App\Http\Middleware\AuthenticateMcpToken::class,
            ])->group(base_path('routes/mcp.php'));

            /*
             * Inbound callbacks from other people's servers -- currently Meta's
             * WhatsApp Cloud API. Registered here for the same reason as the
             * MCP endpoint: no session and no CSRF, neither of which a webhook
             * can produce and both of which would only be a liability on a
             * route the whole internet can reach.
             *
             * Each route names its own proof of authenticity. The throttle is
             * the one thing they share, and it is a flood guard rather than a
             * quota: it sits well above anything Meta actually sends, because a
             * webhook this endpoint drops is a message the studio never sees.
             */
            Route::middleware(['throttle:webhooks'])
                ->group(base_path('routes/webhooks.php'));

            /*
             * Backups and license checks from client-built software Chakra
             * App Studio maintains, on a different server entirely. Same
             * shape as the MCP endpoint above -- a bearer token is the only
             * way in, and there is no session for it to ride on.
             */
            Route::middleware([
                'throttle:saas-api',
                \App\Http\Middleware\AuthenticateSaasProduct::class,
            ])->group(base_path('routes/saas-api.php'));

            /*
             * Chakra Planner, the desktop app. Same no-session shape; the
             * token check is inside the file because signing in and the
             * app's update check come before there is a token.
             */
            Route::middleware([
                'throttle:planner-api',
                \App\Http\Middleware\PlannerJson::class,
            ])->group(base_path('routes/planner-api.php'));

            // The Chakra mobile app (Flutter). Same shape as the planner's.
            Route::middleware([
                'throttle:mobile-api',
                \App\Http\Middleware\PlannerJson::class,
            ])->group(base_path('routes/mobile-api.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // The daily Instagram sync rides on any page visit from the morning, one
        // account per visit, after the response (cron does not fire here).
        $middleware->web(append: [\App\Http\Middleware\EnsureInstagramSyncedDaily::class, \App\Http\Middleware\SendShortsSummaryDaily::class, \App\Http\Middleware\SendDmInstagramAlertDaily::class]);

        $middleware->alias([
            'recurring.catchup' => \App\Http\Middleware\EnsureRecurringInvoicesGenerated::class,
            'routines.catchup' => \App\Http\Middleware\EnsureRoutinesGenerated::class,
            'instagram.catchup' => \App\Http\Middleware\EnsureInstagramSyncedDaily::class,
            'recognitions.catchup' => \App\Http\Middleware\EnsureRecognitionsAwarded::class,
            'scheduled-flows.catchup' => \App\Http\Middleware\EnsureScheduledFlowsRun::class,
            'admin' => \App\Http\Middleware\EnsureUserIsAdmin::class,
            'client' => \App\Http\Middleware\EnsureUserIsClient::class,
            'module' => \App\Http\Middleware\EnsureModulePermission::class,
            'portal' => \App\Http\Middleware\EnsurePortalSectionEnabled::class,
            'logs-work' => \App\Http\Middleware\EnsureUserLogsWork::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
