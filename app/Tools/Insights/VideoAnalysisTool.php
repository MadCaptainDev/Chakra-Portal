<?php

namespace App\Tools\Insights;

use App\Models\User;
use App\Services\Videos\VideoAnalysis;
use App\Tools\ClientResolver;
use App\Tools\Tool;
use App\Tools\ToolException;

/**
 * The Video Analysis page as a tool: the same records and segments
 * (VideoAnalysis), with the same filters.
 */
class VideoAnalysisTool extends Tool
{
    public function name(): string
    {
        return 'video_analysis';
    }

    public function title(): string
    {
        return 'Video analysis: posted reels by type, length, edit time, performance, editor';
    }

    public function group(): string
    {
        return 'Insights';
    }

    public function description(): string
    {
        return 'Every POSTED reel (Reel planner, plus Post-planner rows typed Reel) as records, with totals and segments. '
            .'Only reels that really went out count: planner status Published, an editing card marked posted, or a matched '
            .'Instagram post. Video Ready, Scheduled, Delivered and unposted reels are left out, and so are stories, picture '
            .'posts and YouTube rows (a reel also put on YouTube is still one reel). Segments: format = the video type '
            .'(Information, Comedy / Skit, Rating / Ranking, This or That... from the script\'s tag, else read from the title), '
            .'duration (last cut uploaded to Video review, else the shoot take), edit time (editing card Started time + '
            .'timesheet editing entries), performance (latest Instagram views/likes/engagement; connected accounts only), '
            .'editor (whoever spent the most time), client and month. Filter by posting date range, type, client, editor and '
            .'bucket. Same numbers as the portal\'s Video Analysis page. A null is "no data", never zero. No money. Read-only.';
    }

    public function permission(): ?string
    {
        return 'video-analysis.view';
    }

    public function mcpOnly(): bool
    {
        return true;
    }

    public function schema(): array
    {
        $keys = fn (array $a) => array_keys($a);

        return $this->object([
            'from' => ['type' => 'string', 'description' => 'Optional. Posted on or after, YYYY-MM-DD. Default: 90 days ago. Pass "all" for no start.'],
            'to' => ['type' => 'string', 'description' => 'Optional. Posted on or before, YYYY-MM-DD. Default: today.'],
            'format' => ['type' => 'string', 'description' => 'Optional. Video type slug: talking-head (Information), skit (Comedy / Skit), rating-ranking, this-or-that, green-flag-red-flag, reaction, before-after, tutorial, listicle, rapid-fire, montage, or untagged.'],
            'client' => ['type' => 'string', 'description' => 'Optional. Client id or portal name.'],
            'editor' => ['type' => 'string', 'description' => 'Optional. Editor user id or name (the owner by most time).'],
            'duration' => ['type' => 'string', 'enum' => $keys(VideoAnalysis::DURATIONS), 'description' => 'Optional. Length bucket.'],
            'edit_time' => ['type' => 'string', 'enum' => $keys(VideoAnalysis::EDIT_TIMES), 'description' => 'Optional. Edit time bucket.'],
            'performance' => ['type' => 'string', 'enum' => $keys(VideoAnalysis::PERFORMANCE), 'description' => 'Optional. Views bucket.'],
            'search' => ['type' => 'string', 'description' => 'Optional. Words in the title.'],
            'group_by' => ['type' => 'string', 'enum' => array_merge($keys(VideoAnalysis::GROUPS), ['all', 'none']), 'description' => 'Optional. Which segments to return; default all.'],
            'sort_by' => ['type' => 'string', 'enum' => VideoAnalysis::SORTS, 'description' => 'Optional. Records order; default published_date (the posting day). format = video type.'],
            'ascending' => ['type' => 'boolean', 'description' => 'Optional. Default false (biggest / newest first).'],
            'limit' => ['type' => 'integer', 'description' => 'Optional. Records to return, 0-200; default 25. 0 = summary only.'],
        ]);
    }

    public function handle(array $arguments, User $user): array
    {
        $date = function (string $key, ?string $default) use ($arguments): ?string {
            $v = $arguments[$key] ?? $default;
            if ($v === null || $v === 'all') {
                return null;
            }
            if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $v) || ! strtotime((string) $v)) {
                throw new ToolException("{$key} must be YYYY-MM-DD.");
            }

            return (string) $v;
        };
        $from = $date('from', today()->subDays(89)->toDateString());
        $to = $date('to', today()->toDateString());

        $client = isset($arguments['client']) && $arguments['client'] !== '' ? ClientResolver::resolve($arguments['client']) : null;

        $filters = array_filter([
            'from' => $from,
            'to' => $to,
            'format' => $arguments['format'] ?? null,
            'client' => $client?->name,
            'editor' => $arguments['editor'] ?? null,
            'duration' => $arguments['duration'] ?? null,
            'edit_time' => $arguments['edit_time'] ?? null,
            'performance' => $arguments['performance'] ?? null,
            'q' => $arguments['search'] ?? null,
        ], fn ($v) => $v !== null && $v !== '');

        $rows = VideoAnalysis::records($filters);
        // A client's planner name can differ from its portal name; match it by id too.
        if ($client && $rows->isEmpty()) {
            unset($filters['client']);
            $rows = VideoAnalysis::records($filters)->where('client_id', $client->id)->values();
        }

        $group = $arguments['group_by'] ?? 'all';
        // 'none' matches no grouping, so only the totals come back.
        $summary = VideoAnalysis::summary($rows, $group === 'all' ? null : $group);

        $limit = max(0, min(200, (int) ($arguments['limit'] ?? 25)));
        $records = VideoAnalysis::sort($rows, (string) ($arguments['sort_by'] ?? 'published_date'), ! ($arguments['ascending'] ?? false))
            ->take($limit)->map(fn (array $r) => [
                'id' => $r['id'],
                'title' => $r['title'],
                'client' => $r['client'],
                'type' => VideoAnalysis::formats()[$r['format']] ?? $r['format'],
                'type_from' => $r['format_from'],
                'posted_on' => $r['published_date'],
                'shoot_date' => $r['shoot_date'],
                'duration_seconds' => $r['duration_seconds'],
                'duration_from' => $r['duration_from'],
                'edit_minutes' => $r['edit_minutes'],
                'edit_started' => $r['edit_started'],
                'edit_finished' => $r['edit_finished'],
                'edit_days' => $r['edit_days'],
                'shoot_to_post_days' => $r['shoot_to_post_days'],
                'editor' => $r['editor'],
                'helpers' => $r['helpers'],
                'views' => $r['views'],
                'reach' => $r['reach'],
                'likes' => $r['likes'],
                'comments' => $r['comments'],
                'shares' => $r['shares'],
                'saves' => $r['saves'],
                'engagement' => $r['engagement'],
                'avg_watch_seconds' => $r['avg_watch_seconds'],
                'instagram_link' => $r['permalink'],
                'planner_link' => url($r['planner_url']),
            ])->values()->all();

        $out = [
            'period' => ['from' => $from, 'to' => $to],
            'filters' => array_diff_key($filters, ['from' => 1, 'to' => 1]),
            'totals' => $summary['totals'],
            'segments' => collect($summary['groups'])->map(fn ($g) => $g['segments'])->all(),
            'records_shown' => count($records),
            'records_total' => $rows->count(),
            'records' => $records,
            'page' => url('/video-analysis'),
        ];

        return $out;
    }
}
