<?php

namespace App\Services\GoogleDrive;

use App\Models\GoogleDriveSetting;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * The studio's Google Drive, called as the account that was connected once in
 * Settings -> Google Drive (OAuth, offline access, full "drive" scope so files the
 * team drops straight into a client's folder in Drive are seen too).
 */
class DriveClient
{
    public const AUTH_URL = 'https://accounts.google.com/o/oauth2/v2/auth';

    public const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    public const API = 'https://www.googleapis.com/drive/v3';

    public const UPLOAD = 'https://www.googleapis.com/upload/drive/v3/files';

    public const SCOPES = 'openid email https://www.googleapis.com/auth/drive';

    public const FOLDER = 'application/vnd.google-apps.folder';

    private const FIELDS = 'id,name,mimeType,size,webViewLink,thumbnailLink,modifiedTime,parents,trashed';

    public function __construct(private ?GoogleDriveSetting $settings = null)
    {
        $this->settings ??= GoogleDriveSetting::current();
    }

    public static function redirectUri(): string
    {
        return route('google-drive.callback');
    }

    public function authUrl(string $state): string
    {
        return self::AUTH_URL.'?'.http_build_query([
            'client_id' => $this->settings->oauth_client_id,
            'redirect_uri' => self::redirectUri(),
            'response_type' => 'code',
            'scope' => self::SCOPES,
            'access_type' => 'offline',
            // consent every time, or Google sends no refresh token on a reconnect
            'prompt' => 'consent',
            'include_granted_scopes' => 'true',
            'state' => $state,
        ]);
    }

    /** Swap the sign-in code for tokens; returns [refresh_token, email]. */
    public function exchange(string $code): array
    {
        $r = Http::asForm()->timeout(20)->post(self::TOKEN_URL, [
            'code' => $code,
            'client_id' => $this->settings->oauth_client_id,
            'client_secret' => $this->settings->oauth_client_secret,
            'redirect_uri' => self::redirectUri(),
            'grant_type' => 'authorization_code',
        ]);
        if (! $r->successful() || ! $r->json('refresh_token')) {
            throw new RuntimeException('Google did not hand back a refresh token: '.($r->json('error_description') ?? $r->json('error') ?? $r->status()));
        }
        Cache::put(self::cacheKey(), $r->json('access_token'), now()->addSeconds(max(60, (int) $r->json('expires_in', 3600) - 120)));
        $email = Http::withToken($r->json('access_token'))->timeout(15)
            ->get('https://www.googleapis.com/oauth2/v3/userinfo')->json('email');

        return [$r->json('refresh_token'), $email];
    }

    public static function forget(): void
    {
        Cache::forget(self::cacheKey());
    }

    private static function cacheKey(): string
    {
        return 'google-drive:access-token';
    }

    public function accessToken(): string
    {
        if (! $this->settings->isConnected()) {
            throw new RuntimeException('Google Drive is not connected. Settings → Google Drive.');
        }

        return Cache::remember(self::cacheKey(), now()->addMinutes(50), function () {
            $r = Http::asForm()->timeout(20)->post(self::TOKEN_URL, [
                'client_id' => $this->settings->oauth_client_id,
                'client_secret' => $this->settings->oauth_client_secret,
                'refresh_token' => $this->settings->refresh_token,
                'grant_type' => 'refresh_token',
            ]);
            if (! $r->successful() || ! $r->json('access_token')) {
                throw new RuntimeException('Google Drive sign-in has expired or was removed ('.($r->json('error') ?? $r->status()).'). Reconnect it in Settings → Google Drive.');
            }

            return $r->json('access_token');
        });
    }

    private function http(): PendingRequest
    {
        return Http::withToken($this->accessToken())->acceptJson()->timeout(60);
    }

    private function ok(Response $r, string $what): Response
    {
        if (! $r->successful()) {
            throw new RuntimeException("Google Drive could not {$what}: ".($r->json('error.message') ?? $r->status()));
        }

        return $r;
    }

    /** The folder with this name under the parent, created if missing. */
    public function folder(string $name, ?string $parent = null): string
    {
        $safe = str_replace(["\\", "'"], ["\\\\", "\\'"], $name);
        $q = "name = '{$safe}' and mimeType = '".self::FOLDER."' and trashed = false and '".($parent ?? 'root')."' in parents";
        $found = $this->ok($this->http()->get(self::API.'/files', ['q' => $q, 'fields' => 'files(id)', 'pageSize' => 1]), 'look for a folder')->json('files.0.id');

        return $found ?? $this->ok($this->http()->post(self::API.'/files?fields=id', [
            'name' => $name, 'mimeType' => self::FOLDER, 'parents' => [$parent ?? 'root'],
        ]), 'create a folder')->json('id');
    }

    /** @return array<int, array> files (not folders) directly in a folder */
    public function files(string $folderId, bool $foldersOnly = false): array
    {
        $out = [];
        $token = null;
        do {
            $r = $this->ok($this->http()->get(self::API.'/files', array_filter([
                'q' => "'{$folderId}' in parents and trashed = false and mimeType ".($foldersOnly ? '=' : '!=')." '".self::FOLDER."'",
                'fields' => 'nextPageToken,files('.self::FIELDS.')',
                'pageSize' => 200,
                'pageToken' => $token,
            ])), 'list a folder');
            $out = array_merge($out, $r->json('files', []));
            $token = $r->json('nextPageToken');
        } while ($token);

        return $out;
    }

    public function file(string $id): array
    {
        return $this->ok($this->http()->get(self::API.'/files/'.$id, ['fields' => self::FIELDS]), 'read a file')->json();
    }

    /** Resumable upload, so a 50 MB guidelines PDF goes up the same way as a logo. */
    public function upload(string $path, string $name, string $mime, string $folderId): array
    {
        $start = $this->ok($this->http()->withHeaders([
            'X-Upload-Content-Type' => $mime,
            'X-Upload-Content-Length' => (string) filesize($path),
        ])->post(self::UPLOAD.'?uploadType=resumable&fields='.self::FIELDS, ['name' => $name, 'parents' => [$folderId]]), 'start an upload');

        $session = $start->header('Location');
        if (! $session) {
            throw new RuntimeException('Google Drive did not open an upload.');
        }
        $stream = fopen($path, 'rb');
        try {
            $r = Http::withToken($this->accessToken())->timeout(600)
                ->withBody($stream, $mime)->put($session);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        return $this->ok($r, 'upload the file')->json();
    }

    /** The file's bytes, streamed (stream=true) so big files never sit in memory. */
    public function download(string $id): Response
    {
        return $this->ok(Http::withToken($this->accessToken())->timeout(600)->withOptions(['stream' => true])
            ->get(self::API.'/files/'.$id, ['alt' => 'media']), 'download the file');
    }

    /** Bytes of a Drive thumbnail link (needs the token), or null. */
    public function thumbnail(?string $link): ?string
    {
        if (! $link) {
            return null;
        }
        try {
            // =s400 asks for a 400px thumbnail instead of the default 220px.
            $r = Http::withToken($this->accessToken())->timeout(20)->get(preg_replace('/=s\d+$/', '=s400', $link));
        } catch (\Throwable) {
            return null;
        }

        return $r->successful() ? $r->body() : null;
    }

    /** To Drive's bin (30 days to restore), never a hard delete. */
    public function trash(string $id): void
    {
        $r = $this->http()->patch(self::API.'/files/'.$id, ['trashed' => true]);
        if ($r->status() !== 404) {
            $this->ok($r, 'move the file to the bin');
        }
    }

    public function moveFile(string $id, ?string $from, string $to): void
    {
        $this->ok($this->http()->patch(self::API.'/files/'.$id.'?'.http_build_query(array_filter([
            'addParents' => $to, 'removeParents' => $from, 'fields' => 'id',
        ])), []), 'move the file');
    }

    public function rename(string $id, string $name): void
    {
        $this->ok($this->http()->patch(self::API.'/files/'.$id, ['name' => $name]), 'rename a folder');
    }
}
