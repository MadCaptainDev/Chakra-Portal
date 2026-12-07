<?php

namespace Tests\Feature;

use App\Http\Controllers\InstagramLinkController;
use App\Models\Client;
use App\Models\InstagramSetting;
use App\Models\SocialAccount;
use App\Models\User;
use App\Services\Instagram\InstagramGraph;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Reconnecting Instagram from an ig/{token} link, with nobody signed in. */
class InstagramLinkTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        InstagramSetting::current()->update(['app_id' => '1122334455', 'app_secret' => 'instagram-app-secret']);
    }

    /** Instagram answering the whole exchange happily. */
    private function fakeInstagram(string $username = 'djthangamaligai', string $userId = '17841400000000001'): void
    {
        Http::fake([
            'api.instagram.com/oauth/access_token' => Http::response([
                'access_token' => 'IGQV-short-lived',
                'user_id' => $userId,
                'permissions' => ['instagram_business_basic', 'instagram_business_manage_insights'],
            ]),
            'graph.instagram.com/access_token*' => Http::response([
                'access_token' => 'IGQV-long-lived',
                'token_type' => 'bearer',
                'expires_in' => 5184000,
            ]),
            'graph.instagram.com/*/me*' => Http::response([
                'user_id' => $userId,
                'username' => $username,
                'account_type' => 'BUSINESS',
                'followers_count' => 4210,
                'media_count' => 312,
                // A realistic-length signed CDN URL. The first live connection
                // (thechakra_productions) failed here: the column was 500
                // chars and Instagram's real URLs run past 600. Left long on
                // purpose so a regression in the column width fails loudly
                // instead of only in production.
                'profile_picture_url' => 'https://scontent-bom5-1.cdninstagram.com/v/t51.82787-19/'
                    .'560346598_17850158463565470_8731637826199421232_n.jpg?stp=dst-jpg_s206x206_tt6'
                    .'&_nc_cat=111&ccb=7-5&_nc_sid=bf7eb4&efg=eyJ2ZW5jb2RlX3RhZyI6InByb2ZpbGVfcGljLnd3dy4xMDI0LkMzIn0'
                    .'&_nc_ohc=7VX1Og4LyLoQ7kNvwGjFT6w&_nc_oc=AdphbtNZ9P5t68U9BATLGygKKw5qXcQ-BiM4CB8SzLLxlkxxDsc1oCiwzUerapEyI7IImiXPitoHScUKS3GnXJym'
                    .'&_nc_zt=24&_nc_ht=scontent-bom5-1.cdninstagram.com&edm=AP4hL3IEAAAA'
                    .'&_nc_gid=0mB33WPuVf4FpKwQo83WqA&_nc_tpa=Q5bMBQLYbDk6xz8bgOE3-PlwNgb5b-c-2mjsYXWaKWk8Gw4gfFqNytM0ozvPVJ-D1j-RWc9il0ohx7A8Bw'
                    .'&oh=00_AQGyNFDkp4R8d4J6QT3UfrYkEpDU3p2_7IMQ8zeRJmwDbw&oe=6A88ED00',
            ]),
        ]);
    }

    private function begin(Client $client): string
    {
        $token = $client->refresh()->instagram_link_token;

        $this->post(route('instagram.link.start', $token))->assertRedirectContains(InstagramGraph::AUTHORIZE_URL);

        return session('instagram.oauth')['state'];
    }

    public function test_an_unknown_token_is_a_404(): void
    {
        $this->get(route('instagram.link', str_repeat('x', 32)))->assertNotFound();
    }

    public function test_the_link_page_opens_without_signing_in(): void
    {
        $client = Client::create(['name' => 'Zira']);
        $url = InstagramLinkController::urlFor($client);

        $this->get($url)->assertOk()->assertSee('Continue to Instagram');
    }

    public function test_a_guest_reconnects_and_the_link_stops_working(): void
    {
        $client = Client::create(['name' => 'Zira']);
        InstagramLinkController::urlFor($client);
        $token = $client->refresh()->instagram_link_token;
        $this->fakeInstagram();

        $state = $this->begin($client);
        $this->assertSame($client->id, session('instagram.oauth')['client_id']);

        $this->get(route('instagram.callback', ['code' => 'AQB-code', 'state' => $state]))
            ->assertRedirect(route('instagram.link.done'));

        $this->get(route('instagram.link.done'))->assertSee("You're connected", false);
        $this->assertSame($client->id, SocialAccount::sole()->client_id);
        $this->assertNull($client->refresh()->instagram_link_token);
        $this->get(route('instagram.link', $token))->assertNotFound();
    }

    public function test_a_guest_on_the_callback_without_a_link_is_sent_to_login(): void
    {
        $this->get(route('instagram.callback', ['code' => 'x', 'state' => 'y']))->assertRedirect(route('login'));
    }

    public function test_a_link_revoked_mid_flow_does_not_connect(): void
    {
        $client = Client::create(['name' => 'Zira']);
        InstagramLinkController::urlFor($client);
        $this->fakeInstagram();
        $state = $this->begin($client);

        $client->forceFill(['instagram_link_token' => null])->save();

        $this->get(route('instagram.callback', ['code' => 'AQB-code', 'state' => $state]))
            ->assertRedirect(route('instagram.link.done'));
        $this->assertSame(0, SocialAccount::count());
    }

    public function test_staff_see_the_link_box_for_a_client_with_no_instagram(): void
    {
        $client = Client::create(['name' => 'Zira', 'phone' => '9876543210']);

        $this->actingAs(User::factory()->create())->get(route('clients.show', $client))
            ->assertOk()
            ->assertSee('Send Zira a link')
            ->assertSee('wa.me/919876543210', false);
    }
}
