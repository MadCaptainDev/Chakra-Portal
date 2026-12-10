<?php

namespace App\Http\Controllers;

use App\Models\BrandAsset;
use App\Models\GoogleDriveSetting;
use App\Services\GoogleDrive\DriveClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

/** Settings -> Google Drive: the OAuth client from Google Cloud, then "Connect" once. */
class GoogleDriveSettingController extends Controller
{
    public function edit(): View
    {
        return view('google-drive.edit', [
            'settings' => GoogleDriveSetting::current(),
            'redirectUri' => DriveClient::redirectUri(),
            'files' => BrandAsset::count(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'oauth_client_id' => ['required', 'string', 'max:255', 'regex:/\.apps\.googleusercontent\.com$/'],
            'oauth_client_secret' => ['nullable', 'string', 'max:255'],
        ], ['oauth_client_id.regex' => 'That is not an OAuth client ID -- it ends in .apps.googleusercontent.com.']);

        $settings = GoogleDriveSetting::current();
        $changedClient = $settings->oauth_client_id !== $data['oauth_client_id'];
        $settings->oauth_client_id = $data['oauth_client_id'];
        if (filled($data['oauth_client_secret'] ?? null)) {
            $settings->oauth_client_secret = $data['oauth_client_secret'];
            $changedClient = true;
        }
        if ($changedClient) {
            // A token belongs to the OAuth client that issued it.
            $settings->refresh_token = null;
            $settings->connected_at = null;
            DriveClient::forget();
        }
        $settings->updated_by_id = $request->user()->id;
        $settings->save();

        return back()->with('status', $settings->hasClient() ? 'Saved. Now press Connect Google Drive.' : 'Saved. Add the client secret too.');
    }

    public function connect(Request $request): RedirectResponse
    {
        $settings = GoogleDriveSetting::current();
        if (! $settings->hasClient()) {
            return back()->with('error', 'Save the OAuth client ID and secret first.');
        }
        $state = Str::random(40);
        $request->session()->put('google_drive_state', $state);

        return redirect()->away((new DriveClient($settings))->authUrl($state));
    }

    public function callback(Request $request): RedirectResponse
    {
        $expected = $request->session()->pull('google_drive_state');
        $to = redirect()->route('google-drive.edit');
        if (! $expected || ! hash_equals($expected, (string) $request->query('state'))) {
            return $to->with('error', 'That sign-in link was not started here, or it expired. Press Connect again.');
        }
        if ($request->filled('error') || ! $request->filled('code')) {
            return $to->with('error', 'Google sign-in was cancelled ('.$request->query('error', 'no code').').');
        }

        $settings = GoogleDriveSetting::current();
        try {
            [$refresh, $email] = (new DriveClient($settings))->exchange((string) $request->query('code'));
        } catch (Throwable $e) {
            report($e);

            return $to->with('error', $e->getMessage());
        }
        $settings->forceFill([
            'refresh_token' => $refresh, 'account_email' => $email, 'connected_at' => now(), 'updated_by_id' => $request->user()->id,
        ])->save();

        return $to->with('status', 'Google Drive connected'.($email ? ' as '.$email : '').'. Brand kits now save there.');
    }

    public function disconnect(Request $request): RedirectResponse
    {
        GoogleDriveSetting::current()->forceFill(['refresh_token' => null, 'connected_at' => null, 'updated_by_id' => $request->user()->id])->save();
        DriveClient::forget();

        return back()->with('status', 'Disconnected. The files stay in Google Drive.');
    }
}
