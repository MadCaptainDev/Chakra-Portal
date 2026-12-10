<?php

namespace Tests\Feature;

use App\Models\McpToken;
use App\Models\PortfolioItem;
use App\Models\Proposal;
use App\Models\User;
use App\Support\ProposalBlocks;
use App\Tools\Proposals\ProposalGuide;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The slide-deck format (the Riya proposal design): its blocks, the deck
 * the client clicks through, videos, and the connector tools that build it.
 */
class ProposalDeckTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        File::deleteDirectory(public_path('uploads/proposals/videos'));
        parent::tearDown();
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => User::ROLE_ADMIN]);
    }

    /** @return array<string, mixed> */
    private function tool(User $user, string $name, array $arguments = []): array
    {
        $token = McpToken::issue($user, 'Test')['plain'];
        $result = $this->withHeaders(['Authorization' => 'Bearer '.$token])
            ->postJson(route('mcp'), [
                'jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call',
                'params' => ['name' => $name, 'arguments' => $arguments],
            ])->assertOk()->json('result');

        $this->assertArrayNotHasKey('isError', $result, 'Tool error: '.$result['content'][0]['text']);

        return json_decode($result['content'][0]['text'], true);
    }

    /** A deck using every block made for it, from the guide's own examples. */
    private function deckSections(): array
    {
        $ex = ProposalGuide::EXAMPLES;

        return [
            ['key' => 'cover', 'type' => 'cover', 'data' => ['eyebrow' => 'Proposal', 'brand' => 'production', 'title' => 'Makeup Management **System**', 'client_name' => 'Riya Makeover Artist', 'date_label' => '11 December 2026']],
            ['key' => 'proof', 'type' => 'section', 'data' => ['number' => '01', 'title' => 'Already working together', 'headline' => 'We put Riya in front of **lakhs**', 'lede' => 'The site is the next step.', 'theme' => 'dark', 'blocks' => [$ex['stats'], $ex['video']]]],
            ['key' => 'pain', 'type' => 'section', 'data' => ['number' => '02', 'title' => 'The situation', 'headline' => 'Where bookings **leak**', 'blocks' => [$ex['problems']]]],
            ['key' => 'modules', 'type' => 'section', 'data' => ['number' => '03', 'title' => 'Inside', 'blocks' => [$ex['tabs']]]],
            ['key' => 'packages', 'type' => 'section', 'data' => ['number' => '04', 'title' => 'The proposal', 'blocks' => [$ex['packages']]]],
            ['key' => 'compare', 'type' => 'section', 'data' => ['number' => '05', 'title' => 'Side by side', 'blocks' => [$ex['compare']]]],
            ['key' => 'plan', 'type' => 'section', 'data' => ['number' => '06', 'title' => 'Payments', 'blocks' => [$ex['payment_plan']]]],
            ['key' => 'next', 'type' => 'section', 'data' => ['number' => '07', 'title' => 'Next steps', 'blocks' => [$ex['checklist'], $ex['table']]]],
        ];
    }

    public function test_a_deck_is_built_through_the_connector_and_shown_as_slides_on_the_client_link(): void
    {
        $admin = $this->admin();

        $created = $this->tool($admin, 'create_proposal', [
            'title' => 'Riya — Makeup Management System',
            'format' => 'deck',
            'sections' => $this->deckSections(),
        ]);

        $this->assertSame('deck', $created['format']);
        $this->assertSame([], $created['problems']);
        $this->assertStringContainsString('/deck', $created['deck_url']);

        $proposal = Proposal::findOrFail($created['id']);
        $token = $proposal->issuePublicToken();

        $this->get(route('proposals.public', $token))
            ->assertOk()
            ->assertSee('class="dnav"', false)                       // slide navigation
            ->assertSee('Makeup Management <em>System</em>', false)   // **word** highlight on the cover
            ->assertSee('Where bookings <em>leak</em>', false)
            ->assertSee('54.5 L')
            ->assertSee('youtube-nocookie.com/embed/dQw4w9WgXcQ', false)
            ->assertSee('data-k="3"', false)                          // problem points to package 3
            ->assertSee('Choose this package')
            ->assertSee('data-amt="7500-9000"', false)               // payment plan with GST switch
            ->assertSee('Show with 18% GST included')
            ->assertSee('Show only the differences')
            ->assertSee('Comment on this slide')
            ->assertSee(route('proposals.public.comment', $token), false);

        // The PDF of a deck still prints, every deck block in its still form.
        $this->get(route('proposals.public-pdf', $token))->assertOk()->assertHeader('content-type', 'application/pdf');

        // A comment left on a slide lands on that section.
        $this->post(route('proposals.public.comment', $token), [
            'author_name' => 'Riya', 'body' => 'Can Package 01 include 15 works?', 'section_key' => 'packages',
        ])->assertRedirect(route('proposals.public', $token).'#section-packages');
        $this->assertSame('packages', $proposal->comments()->first()->section_key);
    }

    public function test_staff_preview_any_proposal_as_slides_and_the_document_format_is_unchanged(): void
    {
        $admin = $this->admin();
        $proposal = Proposal::create([
            'title' => 'Doc', 'status' => Proposal::STATUS_DRAFT, 'created_by_id' => $admin->id,
            'sections' => ProposalBlocks::normalizeSections($this->deckSections()),
        ]);

        $this->assertSame(Proposal::FORMAT_DOCUMENT, $proposal->fresh()->format);

        $this->actingAs($admin)->get(route('proposals.deck', $proposal))->assertOk()->assertSee('class="dnav"', false)
            ->assertDontSee('Comment on this slide');
        $this->actingAs($admin)->get(route('proposals.show', $proposal))->assertOk()->assertSee('Preview as slides');

        // On its link a document is still the A4 pages, with the still versions of the deck blocks.
        $token = $proposal->issuePublicToken();
        $this->get(route('proposals.public', $token))->assertOk()
            ->assertDontSee('class="dnav"', false)
            ->assertSee('The fix:')
            ->assertSee('Package 01 · Presence');
    }

    public function test_the_editor_saves_the_format(): void
    {
        $admin = $this->admin();
        $proposal = Proposal::create(['title' => 'X', 'status' => Proposal::STATUS_DRAFT, 'created_by_id' => $admin->id, 'sections' => []]);

        $this->actingAs($admin)->putJson(route('proposals.update', $proposal), [
            'title' => 'X', 'format' => 'deck', 'sections_json' => json_encode($this->deckSections()),
        ])->assertOk();

        $this->assertTrue($proposal->fresh()->isDeck());

        $this->actingAs($admin)->putJson(route('proposals.update', $proposal), [
            'title' => 'X', 'format' => 'poster', 'sections_json' => '[]',
        ])->assertUnprocessable();
    }

    public function test_a_video_is_uploaded_from_the_editor(): void
    {
        $admin = $this->admin();
        $proposal = Proposal::create(['title' => 'X', 'status' => Proposal::STATUS_DRAFT, 'created_by_id' => $admin->id, 'sections' => []]);

        $path = $this->actingAs($admin)->post(route('proposals.videos.store', $proposal), [
            'video' => UploadedFile::fake()->create('bridal reel.mp4', 2048, 'video/mp4'),
        ], ['Accept' => 'application/json'])->assertOk()->json('path');

        $this->assertStringStartsWith('uploads/proposals/videos/', $path);
        $this->assertFileExists(public_path($path));

        $this->actingAs($admin)->post(route('proposals.videos.store', $proposal), [
            'video' => UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertUnprocessable();
    }

    public function test_videos_are_added_from_a_link_a_file_link_or_the_portfolio(): void
    {
        $admin = $this->admin();
        $proposal = Proposal::create([
            'title' => 'Riya', 'format' => 'deck', 'status' => Proposal::STATUS_DRAFT, 'created_by_id' => $admin->id,
            'sections' => ProposalBlocks::normalizeSections($this->deckSections()),
        ]);

        // An Instagram reel plays in place, on a new slide after "proof".
        $r = $this->tool($admin, 'add_proposal_video', [
            'proposal' => (string) $proposal->id, 'url' => 'https://www.instagram.com/reel/DZU2q0PIxft/?igsh=abc',
            'title' => 'Celebrity makeup reel', 'after' => 'proof', 'headline' => 'Work that **moves** people',
        ]);
        $this->assertSame('https://www.instagram.com/reel/DZU2q0PIxft/?igsh=abc', $r['video']['url']);
        $this->assertSame($r['section'], $r['outline'][2]['key']);
        $this->assertSame('https://www.instagram.com/p/DZU2q0PIxft/embed', ProposalBlocks::videoSource($r['video'])['src']);

        // A direct file link is downloaded into the portal, at the end of an existing slide.
        Http::fake(['cdn.example.com/*' => Http::response(str_repeat('x', 4096), 200, ['Content-Type' => 'video/mp4'])]);
        $r = $this->tool($admin, 'add_proposal_video', [
            'proposal' => (string) $proposal->id, 'url' => 'https://cdn.example.com/reel.mp4', 'section' => 'pain',
        ]);
        $this->assertStringStartsWith('uploads/proposals/videos/', $r['video']['path']);
        $this->assertFileExists(public_path($r['video']['path']));
        $this->assertSame('pain', $r['section']);

        // A portfolio item's video.
        File::ensureDirectoryExists(public_path('uploads/proposals/videos'));
        $item = PortfolioItem::create(['title' => 'Student montage', 'video_url' => 'https://youtu.be/abcdefghijk']);
        $r = $this->tool($admin, 'add_proposal_video', ['proposal' => (string) $proposal->id, 'portfolio_item' => $item->id, 'section' => 'proof']);
        $this->assertSame('https://youtu.be/abcdefghijk', $r['video']['url']);
        $this->assertSame('Student montage', $r['video']['title']);
    }

    public function test_unsafe_video_sources_are_never_kept(): void
    {
        $block = ProposalBlocks::normalizeBlock(['type' => 'video', 'url' => 'javascript:alert(1)', 'path' => '../.env', 'poster' => 'uploads/clients/secret.png']);

        $this->assertSame('', $block['url']);
        $this->assertSame('', $block['path']);
        $this->assertSame('', $block['poster']);
        $this->assertSame('none', ProposalBlocks::videoSource($block)['kind']);

        $this->assertSame('uploads/portfolio/a.mp4', ProposalBlocks::normalizeBlock(['type' => 'video', 'path' => 'uploads/portfolio/a.mp4'])['path']);
        $this->assertSame('', ProposalBlocks::normalizeBlock(['type' => 'video', 'path' => 'uploads/portfolio/a.php'])['path']);
    }

    public function test_amounts_and_rupees(): void
    {
        $block = ProposalBlocks::normalizeBlock(['type' => 'packages', 'items' => [['name' => 'A', 'schedule' => [['label' => 'Start', 'percent' => 30, 'amount' => '₹25,500'], ['label' => 'Bad', 'amount' => 'lots']]]]]);

        $this->assertSame('25500', $block['items'][0]['schedule'][0]['amount']);
        $this->assertSame('', $block['items'][0]['schedule'][1]['amount']);
        $this->assertSame('₹25,500', ProposalBlocks::rupees('25500'));
        $this->assertSame('₹8,850–₹10,620', ProposalBlocks::rupees('7500-9000', 1.18));
        $this->assertSame('12,34,567', ProposalBlocks::indian(1234567));
    }
}
