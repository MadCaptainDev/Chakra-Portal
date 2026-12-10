<?php

namespace Tests\Feature;

use App\Models\BrandAsset;
use App\Models\Client;
use App\Models\GoogleDriveSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BrandKitTest extends TestCase
{
    use RefreshDatabase;

    private const API = 'https://www.googleapis.com/drive/v3/files';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function connect(): void
    {
        GoogleDriveSetting::current()->forceFill([
            'oauth_client_id' => 'x.apps.googleusercontent.com', 'oauth_client_secret' => 's', 'refresh_token' => 'r',
        ])->save();
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => User::ROLE_ADMIN]);
    }

    public function test_connect_signs_in_once_and_keeps_the_refresh_token(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->put(route('google-drive.update'), ['oauth_client_id' => 'abc.apps.googleusercontent.com', 'oauth_client_secret' => 'GOCSPX-1'])
            ->assertSessionHasNoErrors();
        $go = $this->actingAs($admin)->post(route('google-drive.connect'));
        $this->assertStringContainsString('access_type=offline', $go->headers->get('Location'));
        $state = session('google_drive_state');

        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'a', 'refresh_token' => 'r1', 'expires_in' => 3600]),
            'www.googleapis.com/oauth2/v3/userinfo' => Http::response(['email' => 'studio@gmail.com']),
        ]);
        $this->actingAs($admin)->get(route('google-drive.callback', ['state' => 'wrong', 'code' => 'c']))->assertSessionHas('error');
        $this->assertNull(GoogleDriveSetting::current()->refresh_token);

        $this->withSession(['google_drive_state' => $state])->actingAs($admin)
            ->get(route('google-drive.callback', ['state' => $state, 'code' => 'c']))->assertSessionHas('status');
        $s = GoogleDriveSetting::current();
        $this->assertSame(['r1', 'studio@gmail.com'], [$s->refresh_token, $s->account_email]);
        $this->assertTrue($s->isConnected());

        $this->actingAs($admin)->get(route('google-drive.edit'))->assertOk()->assertSee('Connected')->assertSee('studio@gmail.com')->assertSee(route('google-drive.callback'));
        $this->actingAs(User::factory()->create(['role' => User::ROLE_EMPLOYEE]))->get(route('google-drive.edit'))->assertForbidden();
    }

    public function test_upload_goes_to_the_category_folder_and_sync_follows_drive(): void
    {
        $this->connect();
        $client = Client::factory()->create(['name' => 'SVA Hospital']);
        $png = UploadedFile::fake()->image('logo.png', 800, 400);

        Http::fake(function (Request $r) {
            $url = $r->url();
            $q = urldecode($url);

            return match (true) {
                str_contains($url, 'oauth2.googleapis.com/token') => Http::response(['access_token' => 'a', 'expires_in' => 3600]),
                str_contains($url, 'upload/drive/v3/files?uploadType=resumable') => Http::response([], 200, ['Location' => 'https://www.googleapis.com/upload/session/1']),
                str_contains($url, 'upload/session/1') => Http::response(['id' => 'F1', 'name' => 'logo.png', 'mimeType' => 'image/png', 'size' => '2048', 'webViewLink' => 'https://drive.google.com/file/d/F1/view']),
                // listing a client folder: sub-folders, then files
                $r->method() === 'GET' && str_contains($q, "'CLIENT' in parents") && str_contains($q, "mimeType = 'application/vnd.google-apps.folder'") => Http::response(['files' => [['id' => 'LOGO', 'name' => 'Logo'], ['id' => 'GUIDE', 'name' => 'Brand guidelines']]]),
                $r->method() === 'GET' && str_contains($q, "'CLIENT' in parents") => Http::response(['files' => [['id' => 'F9', 'name' => 'notes.txt', 'mimeType' => 'text/plain']]]),
                $r->method() === 'GET' && str_contains($q, "'GUIDE' in parents") => Http::response(['files' => [['id' => 'F2', 'name' => 'SVA guidelines.pdf', 'mimeType' => 'application/pdf', 'size' => '5000000']]]),
                $r->method() === 'GET' && str_contains($q, "'LOGO' in parents") && ! str_contains($q, 'folder\' and trashed') => Http::response(['files' => [['id' => 'F1', 'name' => 'logo-new.png', 'mimeType' => 'image/png']]]),
                // folder lookups by name: Chakra Portal, Clients, SVA Hospital, Logo
                $r->method() === 'GET' && str_contains($q, "name = 'Chakra Portal'") => Http::response(['files' => [['id' => 'ROOT']]]),
                $r->method() === 'GET' && str_contains($q, "name = 'Clients'") => Http::response(['files' => []]),
                $r->method() === 'GET' && str_contains($q, "name = 'SVA Hospital'") => Http::response(['files' => [['id' => 'CLIENT']]]),
                $r->method() === 'GET' && str_contains($q, "name = 'Logo'") => Http::response(['files' => [['id' => 'LOGO']]]),
                $r->method() === 'POST' && str_contains($url, '/drive/v3/files?fields=id') => Http::response(['id' => 'CLIENTS']),
                $r->method() === 'GET' && preg_match('#/files/(CLIENTS|CLIENT)\?#', $url) => Http::response(['id' => 'x', 'trashed' => false]),
                default => Http::response(['files' => []]),
            };
        });

        $admin = $this->admin();
        $this->actingAs($admin)->post(route('clients.brand.store', $client), ['category' => 'logo', 'files' => [$png]])
            ->assertRedirect(route('clients.show', $client).'#brand')->assertSessionHas('status');

        $asset = BrandAsset::sole();
        $this->assertSame(['logo', 'F1', 'LOGO', $admin->id], [$asset->category, $asset->drive_file_id, $asset->drive_folder_id, $asset->uploaded_by_id]);
        $this->assertNotNull($asset->thumb_path, 'a preview is made from the uploaded image');
        $this->assertFileExists(public_path($asset->thumb_path));
        $this->assertSame('CLIENT', $client->fresh()->drive_folder_id);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'uploadType=resumable') && $r['parents'] === ['LOGO']);

        // Someone renamed the logo in Drive, added guidelines, and left a loose file in the client folder.
        $this->actingAs($admin)->post(route('clients.brand.sync', $client))->assertSessionHas('status', 'From Google Drive: 2 new, 1 changed, 0 removed.');
        $this->assertSame(['guidelines', 'logo', 'other'], BrandAsset::orderBy('category')->pluck('category')->all());
        $this->assertSame('logo-new.png', $asset->fresh()->name);

        $page = $this->actingAs($admin)->get(route('clients.show', $client))->assertOk();
        $page->assertSee('Brand kit')->assertSee('SVA guidelines.pdf')->assertSee('logo-new.png')->assertSee(route('clients.brand.download', [$client, $asset]));

        @unlink(public_path($asset->fresh()->thumb_path ?? 'x'));
    }

    public function test_team_can_download_but_not_change_and_nothing_works_unconnected(): void
    {
        $client = Client::factory()->create();
        $asset = BrandAsset::create(['client_id' => $client->id, 'category' => 'logo', 'name' => 'logo.png', 'drive_file_id' => 'F1', 'mime_type' => 'image/png', 'size' => 4]);

        $this->actingAs($this->admin())->post(route('clients.brand.sync', $client))->assertSessionHas('error');
        $this->actingAs($this->admin())->get(route('clients.show', $client))->assertOk()->assertSee('Google Drive is not connected yet');

        $this->connect();
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'a', 'expires_in' => 3600]),
            'www.googleapis.com/drive/v3/files/F1*' => Http::response('PNGDATA'),
        ]);
        $editor = User::factory()->create(['role' => User::ROLE_EMPLOYEE]);
        \App\Models\UserPermission::create(['user_id' => $editor->id, 'module' => 'clients', 'ability' => 'view']);
        $res = $this->actingAs($editor)->get(route('clients.brand.download', [$client, $asset]));
        $res->assertOk();
        $this->assertSame('PNGDATA', $res->streamedContent());
        $this->actingAs($editor)->delete(route('clients.brand.destroy', [$client, $asset]))->assertForbidden();

        $other = Client::factory()->create();
        $this->actingAs($editor)->get(route('clients.brand.download', [$other, $asset]))->assertNotFound();
    }
}
