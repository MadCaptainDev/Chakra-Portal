<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\InstagramSetting;
use App\Models\SocialAccount;
use App\Services\Instagram\InstagramException;
use App\Services\Instagram\InstagramOAuth;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Reconnect Instagram from a link, no sign-in needed.
 *
 * Instagram tokens die after about 60 days unless renewed, and most clients
 * never log in to the portal, so "go to Social and press Connect" never
 * happens. Staff send this link on WhatsApp instead; the client taps it,
 * approves on Instagram, done.
 *
 * Token in the path (ig/{token}), same convention as i/{token}: short,
 * survives WhatsApp, and the token itself is the credential. One use only --
 * InstagramConnectionController::callback() clears it on success.
 */
class InstagramLinkController extends Controller
{
    /** The link for this client, creating its token on first ask. */
    public static function urlFor(Client $client): string
    {
        if (! $client->instagram_link_token) {
            $client->forceFill(['instagram_link_token' => Str::random(32)])->save();
        }

        return route('instagram.link', $client->instagram_link_token);
    }

    public function show(string $token): View
    {
        $client = $this->clientFor($token);

        return view('instagram-link.show', [
            'client' => $client,
            'configured' => InstagramSetting::current()->isConfigured(),
        ]);
    }

    public function start(Request $request, string $token): RedirectResponse
    {
        $client = $this->clientFor($token);

        if (! InstagramSetting::current()->isConfigured()) {
            return back();
        }

        $state = InstagramOAuth::freshState();

        $request->session()->put(InstagramOAuth::SESSION_KEY, [
            'state' => $state,
            'client_id' => $client->id,
            'via_link' => $token,
        ]);

        try {
            return redirect()->away(InstagramOAuth::make()->authorizationUrl($state));
        } catch (InstagramException $e) {
            return redirect()->route('instagram.link', $token)->with('status', $e->userMessage());
        }
    }

    /** Where the callback sends someone who came in through a link. */
    public function done(Request $request): View
    {
        return view('instagram-link.done', [
            'ok' => (bool) $request->session()->get('instagram_link_ok'),
            'message' => $request->session()->get('status'),
        ]);
    }

    private function clientFor(string $token): Client
    {
        abort_if(strlen($token) < 32, 404);

        return Client::where('instagram_link_token', $token)->firstOrFail();
    }

    /** Whether staff should be offered the link for this client. */
    public static function wanted(?SocialAccount $instagram): bool
    {
        return $instagram === null || $instagram->needsReconnect();
    }
}
