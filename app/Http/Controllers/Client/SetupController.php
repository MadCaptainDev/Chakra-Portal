<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Client\Concerns\ResolvesClient;
use App\Http\Controllers\Controller;
use App\Models\ClientSetupCheck;
use App\Support\ClientSetup;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The client's own view of their mandatory setup (App\Support\ClientSetup):
 * what is ready, and what we still need from them -- Google Business
 * Profile access, the Meta ad account, the brief. Who on the team is
 * working on it, and internal notes, stay inside the studio.
 */
class SetupController extends Controller
{
    use ResolvesClient;

    public function index(Request $request): View
    {
        $client = $this->client($request);
        abort_unless(ClientSetup::isDm($client), 404);

        ClientSetup::sync($client);
        $rows = ClientSetup::for($client)->where('status', '!=', ClientSetupCheck::NOT_NEEDED)->values();

        return view('client.setup', [
            'client' => $client,
            'needed' => $rows->where('status', ClientSetup::MISSING)->values(),
            'ready' => $rows->where('status', ClientSetupCheck::DONE)->values(),
            'progress' => ClientSetup::progress($rows),
            'manager' => $client->teamMembers()->wherePivot('is_account_manager', true)->first(),
        ]);
    }
}
