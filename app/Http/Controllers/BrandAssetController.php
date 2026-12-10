<?php

namespace App\Http\Controllers;

use App\Models\BrandAsset;
use App\Models\Client;
use App\Services\GoogleDrive\BrandKit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/** A client's brand kit (Logo, Wordmark, Brand guidelines...) kept in Google Drive. */
class BrandAssetController extends Controller
{
    public function store(Request $request, Client $client, BrandKit $kit): RedirectResponse
    {
        $request->validate([
            'category' => ['required', Rule::in(array_keys(BrandAsset::CATEGORIES))],
            'files' => ['required', 'array', 'max:20'],
            'files.*' => ['file', 'max:512000'],
        ]);
        if (! BrandKit::ready()) {
            return $this->back($client)->with('error', 'Google Drive is not connected yet. An admin connects it in Settings → Google Drive.');
        }

        $done = 0;
        try {
            foreach ($request->file('files') as $file) {
                $kit->upload($client, $request->input('category'), $file, $request->user());
                $done++;
            }
        } catch (Throwable $e) {
            report($e);

            return $this->back($client)->with('error', ($done ? "{$done} uploaded, then: " : '').$e->getMessage());
        }

        return $this->back($client)->with('status', $done.' '.str('file')->plural($done).' saved to Google Drive → '.BrandAsset::CATEGORIES[$request->input('category')].'.');
    }

    public function sync(Client $client, BrandKit $kit): RedirectResponse
    {
        if (! BrandKit::ready()) {
            return $this->back($client)->with('error', 'Google Drive is not connected yet.');
        }
        try {
            [$added, $updated, $removed] = $kit->sync($client);
        } catch (Throwable $e) {
            report($e);

            return $this->back($client)->with('error', $e->getMessage());
        }

        return $this->back($client)->with('status', ($added + $updated + $removed) === 0
            ? 'Already up to date with Google Drive.'
            : "From Google Drive: {$added} new, {$updated} changed, {$removed} removed.");
    }

    public function download(Client $client, BrandAsset $asset, BrandKit $kit): StreamedResponse|RedirectResponse
    {
        abort_unless($asset->client_id === $client->id, 404);
        // Google Docs/Sheets/Slides have no file to download; open them in Drive instead.
        if (str_starts_with((string) $asset->mime_type, 'application/vnd.google-apps')) {
            return $asset->web_view_link ? redirect()->away($asset->web_view_link) : $this->back($client);
        }
        try {
            $response = app(\App\Services\GoogleDrive\DriveClient::class)->download($asset->drive_file_id);
        } catch (Throwable $e) {
            report($e);

            return $this->back($client)->with('error', $e->getMessage());
        }
        $body = $response->toPsrResponse()->getBody();

        return response()->streamDownload(function () use ($body) {
            while (! $body->eof()) {
                echo $body->read(1024 * 256);
                flush();
            }
        }, $asset->name, array_filter([
            'Content-Type' => $asset->mime_type ?: 'application/octet-stream',
            'Content-Length' => $asset->size ?: null,
        ]));
    }

    public function update(Request $request, Client $client, BrandAsset $asset): RedirectResponse
    {
        abort_unless($asset->client_id === $client->id, 404);
        $request->validate(['category' => ['required', Rule::in(array_keys(BrandAsset::CATEGORIES))]]);
        // Moves the file to that category's folder in Drive too, so the two never disagree.
        try {
            app(BrandKit::class)->move($asset, $request->input('category'));
        } catch (Throwable $e) {
            report($e);

            return $this->back($client)->with('error', $e->getMessage());
        }

        return $this->back($client)->with('status', 'Moved to '.BrandAsset::CATEGORIES[$asset->category].'.');
    }

    public function logo(Client $client, BrandAsset $asset, BrandKit $kit): RedirectResponse
    {
        abort_unless($asset->client_id === $client->id, 404);
        try {
            $kit->useAsLogo($asset);
        } catch (Throwable $e) {
            return $this->back($client)->with('error', $e->getMessage());
        }

        return $this->back($client)->with('status', $asset->name.' is now the client logo across the portal.');
    }

    public function destroy(Client $client, BrandAsset $asset, BrandKit $kit): RedirectResponse
    {
        abort_unless($asset->client_id === $client->id, 404);
        try {
            $kit->remove($asset);
        } catch (Throwable $e) {
            report($e);

            return $this->back($client)->with('error', $e->getMessage());
        }

        return $this->back($client)->with('status', 'Moved to the Google Drive bin (restorable there for 30 days).');
    }

    private function back(Client $client): RedirectResponse
    {
        return redirect()->to(route('clients.show', $client).'#brand');
    }
}
