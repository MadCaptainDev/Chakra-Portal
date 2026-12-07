<?php

namespace App\Http\Middleware;

use App\Support\DmInstagram;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * The daily "DM client Instagram not connected" alert, from 10 AM, on the
 * first page visit -- the scheduler cannot be relied on here. The command
 * instagram:dm-check claims the same day key, so it never goes twice.
 */
class SendDmInstagramAlertDaily
{
    public const FROM_HOUR = 10;

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (app()->runningUnitTests() || now()->hour < self::FROM_HOUR) {
            return $response;
        }

        if (self::claimToday()) {
            defer(function () {
                try {
                    DmInstagram::alert();
                } catch (Throwable $e) {
                    report($e);
                }
            });
        }

        return $response;
    }

    public static function claimToday(): bool
    {
        return Cache::add('dm-instagram-alert-'.today()->toDateString(), true, now()->endOfDay());
    }
}
