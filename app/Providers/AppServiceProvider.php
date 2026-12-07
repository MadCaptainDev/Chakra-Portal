<?php

namespace App\Providers;

use App\Models\AiSetting;
use App\Models\Routine;
use App\Models\User;
use App\Models\WhatsappSendLog;
use App\Services\Ai\ChatModel;
use App\Services\Ai\Claude;
use App\Services\Ai\Groq;
use App\Support\Permission;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        /*
         * Which model the studio's assistant talks to, decided by the
         * settings row rather than by this file -- so the studio can move
         * between a free tier and a paid one on a screen.
         *
         * Bound as an interface so the tests can hand AdminAgent a scripted
         * model: a fake that has to fake a provider's wire format would be
         * testing the provider, not this portal. Groq's own translation is
         * tested separately, against Http::fake.
         *
         * Resolved per use, never cached as a singleton: the provider can
         * change mid-process, and a queue worker lives for minutes.
         */
        $this->app->bind(ChatModel::class, fn () => AiSetting::current()->providerName() === AiSetting::PROVIDER_ANTHROPIC
            ? new Claude
            : new Groq);
    }

    /**
     * Wire the module permissions into Laravel's own authorization, so the
     * rest of the app can use @can and $this->authorize() rather than
     * learning a bespoke vocabulary.
     */
    public function boot(): void
    {
        // Video review keeps moving on ordinary traffic (the every-minute job
        // does not run here): after any web page has been sent. See ReviewPulse.
        if (! $this->app->runningInConsole()) {
            $this->app->terminating(fn () => \App\Services\ReviewPulse::tick());
            // Meeting reminders, same reason: at most once a minute after a page is sent.
            $this->app->terminating(function () {
                try {
                    \App\Support\PersonalCalendar::remind();
                } catch (\Throwable $e) {
                    report($e);
                }
            });
        }

        // The monthly Gemini spend limit, on every Gemini call made through
        // the HTTP client: refused before sending when the month is used up,
        // and priced from Google's token counts after. See GeminiBudget.
        \Illuminate\Support\Facades\Http::globalRequestMiddleware(fn ($request) => \App\Services\Ai\GeminiBudget::guard($request));
        \Illuminate\Support\Facades\Http::globalMiddleware(fn (callable $handler) => fn ($request, array $options) => $handler($request, $options)
            ->then(fn ($response) => \App\Services\Ai\GeminiBudget::meter($request, $response)));

        // Short morph aliases for routine subjects (stored on occurrences)
        // and WhatsApp send log targets (stored on whatsapp_send_logs).
        Relation::enforceMorphMap(array_merge(
            Routine::SUBJECT_MORPH_MAP,
            WhatsappSendLog::LOGGABLE_MORPH_MAP,
        ));

        // Routes kept in their own file. loadRoutesFrom skips this when
        // routes are cached, so route:cache still picks them up.
        $this->loadRoutesFrom(base_path('routes/showreel.php'));

        /*
         * Admins pass everything. Returning null rather than false on the
         * miss is the important part -- false would short-circuit the gate
         * and refuse everyone who is not an admin, defeating the whole
         * system. null means "no opinion, carry on".
         */
        Gate::before(fn (User $user) => $user->isAdmin() ? true : null);

        foreach (Permission::MODULES as $module => $config) {
            foreach ($config['abilities'] as $ability) {
                Gate::define(
                    $module.'.'.$ability,
                    fn (User $user) => $user->hasPermission($module, $ability)
                );
            }
        }

        /*
         * The MCP endpoint's rate limit.
         *
         * Counted per token rather than per IP: an AI client is chatty by
         * nature and several people behind one office connection must not
         * throttle each other. Falls back to the IP for an unauthenticated
         * request, which is what a brute-force attempt on the token looks like
         * -- and is the case the limit actually matters for.
         */
        RateLimiter::for('mcp', fn (Request $request) => Limit::perMinute(120)
            ->by($request->bearerToken() ?: $request->ip()));

        /*
         * Inbound webhooks.
         *
         * Set high on purpose. Meta batches events and retries anything it does
         * not get a prompt 200 for, so a limit tight enough to be a quota would
         * turn a busy hour into lost messages and, if enough 429s pile up, into
         * Meta disabling the subscription. This is a flood guard against
         * somebody who found the URL, nothing finer -- the signature check is
         * what actually keeps them out.
         *
         * Counted per IP, which is the only thing an unauthenticated caller
         * offers. Meta posts from a wide range, so no legitimate sender is
         * anywhere near this.
         */
        RateLimiter::for('webhooks', fn (Request $request) => Limit::perMinute(600)
            ->by($request->ip()));

        /*
         * The backup + license API. Counted per token like 'mcp' above, for
         * the same reason -- but set lower: this is a handful of scheduled
         * backup uploads and license checks a day per product, not a chatty
         * AI client, so a much smaller ceiling still leaves comfortable room
         * while catching a misconfigured script stuck in a retry loop.
         */
        RateLimiter::for('saas-api', fn (Request $request) => Limit::perMinute(20)
            ->by($request->bearerToken() ?: $request->ip()));

        /*
         * SendWhatsappCampaignMessage's own queue throttle. Meta paces sends
         * in batches rather than accepting a burst -- 40/minute roughly
         * matches the reference spec's batchSize=20 every 30s, expressed as
         * the one number Illuminate\Queue\Middleware\RateLimited needs.
         */
        RateLimiter::for('whatsapp-campaign', fn () => Limit::perMinute(40));

        /*
         * Chakra Planner. Per token like 'mcp': a whole team behind one
         * office connection must not throttle each other. Generous because
         * the app fetches a few pages of items on start and polls when live
         * updates are off; sign-in has its own tighter per-email limit.
         */
        RateLimiter::for('planner-api', fn (Request $request) => Limit::perMinute(300)
            ->by($request->bearerToken() ?: $request->ip()));
        RateLimiter::for('mobile-api', fn (Request $request) => Limit::perMinute(240)
            ->by($request->bearerToken() ?: $request->ip()));
    }
}
