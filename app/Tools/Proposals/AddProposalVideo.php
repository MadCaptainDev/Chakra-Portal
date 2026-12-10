<?php

namespace App\Tools\Proposals;

use App\Models\PortfolioItem;
use App\Models\User;
use App\Support\ProposalBlocks;
use App\Tools\Tool;
use App\Tools\ToolException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Put a video on a proposal: a link that plays in place (YouTube,
 * Instagram, Vimeo, Drive), a direct video file downloaded into the portal
 * so it keeps playing whatever happens to the original, or a portfolio
 * item's own video. The block goes at the end of an existing section, or
 * on a new slide of its own.
 *
 * A file on somebody's computer cannot travel through this tool -- that is
 * the editor's Upload button.
 */
class AddProposalVideo extends Tool
{
    /** The largest file downloaded from a direct link, in MB. */
    public const MAX_MB = 200;

    public function name(): string
    {
        return 'add_proposal_video';
    }

    public function description(): string
    {
        return 'Add a video to a proposal (deck or document). Give exactly one of: url (YouTube, Instagram '
            .'reel, Vimeo or Google Drive link -- plays in place; or a direct .mp4/.webm/.mov link, which is '
            .'downloaded into the portal), or portfolio_item (id from list_portfolio). It goes at the end of '
            .'section (its key) or, without one, on a new slide after "after". Returns the section key and '
            .'any problems. Videos on someone\'s computer are uploaded in the editor instead.';
    }

    public function permission(): ?string
    {
        return 'proposals.edit';
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function mcpOnly(): bool
    {
        return true;
    }

    public function schema(): array
    {
        return $this->object([
            'proposal' => ['type' => 'string', 'description' => 'Its id, or words from its title.'],
            'url' => ['type' => 'string', 'description' => 'A YouTube / Instagram / Vimeo / Drive link, or a direct video file link.'],
            'portfolio_item' => ['type' => 'integer', 'description' => 'Use this portfolio item\'s video (id from list_portfolio).'],
            'title' => ['type' => 'string', 'description' => 'Shown under the video, e.g. "The bridal reel".'],
            'caption' => ['type' => 'string', 'description' => 'One line under the title, e.g. "20.3 L views". Only real figures.'],
            'shape' => ['type' => 'string', 'enum' => ['portrait', 'landscape', 'square'], 'description' => 'portrait for reels (default), landscape for YouTube-style.'],
            'section' => ['type' => 'string', 'description' => 'Key of the section to add it to (from get_proposal). Leave out for a new slide.'],
            'after' => ['type' => 'string', 'description' => 'For a new slide: the key of the section it follows. Default: the end.'],
            'headline' => ['type' => 'string', 'description' => 'For a new slide: its headline, e.g. "Work that already **moves** people".'],
        ], ['proposal']);
    }

    public function handle(array $arguments, User $user): array
    {
        $proposal = ProposalToolSupport::find($arguments['proposal'] ?? null);

        $url = trim((string) ($arguments['url'] ?? ''));
        $itemId = $arguments['portfolio_item'] ?? null;

        if (($url === '') === ($itemId === null || $itemId === '')) {
            throw new ToolException('Give exactly one of url or portfolio_item.');
        }

        $block = [
            'type' => 'video',
            'path' => '',
            'url' => '',
            'poster' => '',
            'title' => trim((string) ($arguments['title'] ?? '')),
            'caption' => trim((string) ($arguments['caption'] ?? '')),
            'shape' => $arguments['shape'] ?? 'portrait',
        ];
        $notes = [];

        if ($url !== '') {
            if (! preg_match('~^https?://~i', $url)) {
                throw new ToolException('The url must start with http:// or https://.');
            }

            $source = ProposalBlocks::videoSource(['path' => '', 'url' => $url]);
            if ($source['kind'] === 'file') {
                $block['path'] = $this->download($url);
                $notes[] = 'The video was downloaded into the portal, so it keeps playing even if the original link goes.';
            } else {
                $block['url'] = $url;
                if ($source['kind'] === 'link') {
                    $notes[] = 'That link is not one the deck can play in place, so it shows as a "Watch" button. YouTube, Instagram, Vimeo and Google Drive links play inside the slide.';
                }
            }
        } else {
            $item = PortfolioItem::find((int) $itemId) ?? throw new ToolException('There is no portfolio item #'.$itemId.'. Call list_portfolio.');
            $block['title'] = $block['title'] ?: (string) $item->title;
            if ($item->video_path && is_file(public_path($item->video_path))) {
                $block['path'] = $item->video_path;
            } elseif ($item->video_url) {
                $block['url'] = $item->video_url;
            } else {
                throw new ToolException('Portfolio item #'.$item->id.' has no video file or link.');
            }
            $block['poster'] = (string) ($item->thumbnail_path ?? '');
        }

        $sections = $proposal->normalizedSections();
        $sectionKey = trim((string) ($arguments['section'] ?? ''));

        if ($sectionKey !== '') {
            $at = array_search($sectionKey, array_column($sections, 'key'), true);
            if ($at === false || $sections[$at]['type'] !== 'section') {
                throw new ToolException('There is no section "'.$sectionKey.'". The keys are: '.implode(', ', array_column($sections, 'key')).'.');
            }
            $sections[$at]['data']['blocks'][] = $block;
        } else {
            $sectionKey = 'video-'.Str::lower(Str::random(6));
            $new = ['key' => $sectionKey, 'type' => 'section', 'data' => [
                'number' => '', 'title' => $block['title'] ?: 'Our work', 'new_page' => true,
                'headline' => trim((string) ($arguments['headline'] ?? '')), 'lede' => '', 'theme' => 'dark',
                'blocks' => [$block],
            ]];

            $after = trim((string) ($arguments['after'] ?? ''));
            if ($after !== '') {
                $index = array_search($after, array_column($sections, 'key'), true);
                if ($index === false) {
                    throw new ToolException('There is no section "'.$after.'" to add after.');
                }
                array_splice($sections, $index + 1, 0, [$new]);
            } else {
                $sections[] = $new;
            }
        }

        $proposal->sections = ProposalBlocks::normalizeSections($sections);
        $proposal->save();

        $stored = collect($proposal->normalizedSections())->firstWhere('key', $sectionKey);
        $kept = collect($stored['data']['blocks'] ?? [])->last();
        if (($kept['path'] ?? '') === '' && ($kept['url'] ?? '') === '') {
            $notes[] = 'The video could not be kept -- check the link.';
        }

        return [
            'saved' => true,
            'section' => $sectionKey,
            'video' => $kept,
            'notes' => $notes,
            'outline' => ProposalToolSupport::outline($proposal),
        ] + ProposalToolSupport::urls($proposal);
    }

    /** A direct video link, stored under public/uploads/proposals/videos. */
    private function download(string $url): string
    {
        try {
            $response = Http::timeout(120)->withOptions(['stream' => true])->get($url);
        } catch (Throwable) {
            throw new ToolException('The video could not be downloaded from that link.');
        }

        if (! $response->successful()) {
            throw new ToolException('The link answered '.$response->status().', so the video was not downloaded.');
        }

        $type = strtolower((string) $response->header('Content-Type'));
        $extension = match (true) {
            str_contains($type, 'mp4') => 'mp4',
            str_contains($type, 'webm') => 'webm',
            str_contains($type, 'quicktime') => 'mov',
            default => strtolower(pathinfo(parse_url($url, PHP_URL_PATH) ?? '', PATHINFO_EXTENSION)),
        };
        if (! in_array($extension, ProposalBlocks::VIDEO_EXTENSIONS, true) || str_contains($type, 'text/html')) {
            throw new ToolException('That link is not a video file (it answered '.($type ?: 'no type').').');
        }

        $dir = public_path('uploads/proposals/videos');
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        $name = Str::random(16).'-video.'.$extension;
        $target = $dir.'/'.$name;

        $body = $response->toPsrResponse()->getBody();
        $out = fopen($target, 'wb');
        $written = 0;
        while (! $body->eof()) {
            $chunk = $body->read(1024 * 1024);
            $written += strlen($chunk);
            if ($written > self::MAX_MB * 1024 * 1024) {
                fclose($out);
                @unlink($target);
                throw new ToolException('That video is over '.self::MAX_MB.' MB. Use a YouTube or Drive link instead.');
            }
            fwrite($out, $chunk);
        }
        fclose($out);

        if ($written === 0) {
            @unlink($target);
            throw new ToolException('The link returned an empty file.');
        }

        return 'uploads/proposals/videos/'.$name;
    }
}
