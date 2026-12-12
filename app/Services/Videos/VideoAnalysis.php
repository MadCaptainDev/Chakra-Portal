<?php

namespace App\Services\Videos;

use App\Models\SocialInsight;
use App\Models\TimesheetEntry;
use App\Models\Todo;
use App\Models\TodoUpdate;
use App\Models\User;
use App\Support\CompletedVideos;
use App\Support\ContentStyle;
use App\Support\TimesheetVenture;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Every posted reel in Chakra Planner (Reel planner, and Post rows typed Reel;
 * no stories, pictures or separate YouTube rows) as one record, so it can be cut five ways:
 * format, duration, edit timing, performance and editor.
 *
 * Shared by the Video Analysis page (/video-analysis) and the
 * video_analysis MCP tool, so both answer with the same numbers.
 *
 * Where each figure comes from:
 * - Format: the video's type (ContentStyle): its script's tag, else read from the title.
 * - Duration: the last cut uploaded to Video review (review_videos.duration).
 *   With no cut, the take filed on the shoot (shoot_videos.seconds), marked
 *   as "take" because raw footage is longer than the reel.
 * - Edit timing: the editing cards' Started stretches (Todo::workingMinutes),
 *   plus timesheet editing entries named after the video (CompletedVideos::norm).
 *   Started = first move to Started; finished = ready (approved) or the last
 *   Done; shoot to post = the shoot day to the posting day.
 * - Performance: the latest lifetime Instagram insights of the post the item
 *   was matched to. Only connected accounts have them; null is "no data",
 *   never zero.
 * - Editor: whoever spent the most minutes (as on the employee pages);
 *   with no time at all, the card's editor, else the planner's first editor.
 *   A finished video uses CompletedVideos' owner, so the two pages agree.
 */
class VideoAnalysis
{
    /**
     * Format = the video's type (Information, Comedy / Skit, Rating / Ranking...),
     * from ContentStyle. Only posted reels count: one reel is one piece of
     * content, whether or not it also went to YouTube, so YouTube rows, stories
     * and picture posts are all left out (the user's call, 2026-12-12).
     *
     * @return array<string, string>
     */
    public static function formats(): array
    {
        return ContentStyle::labels();
    }

    public const DURATIONS = ['under_15' => 'Under 15s', '15_30' => '15–30s', '30_60' => '30–60s', '60_90' => '60–90s', 'over_90' => 'Over 90s', 'unknown' => 'No length'];

    public const EDIT_TIMES = ['under_1h' => 'Under 1h', '1_3h' => '1–3h', '3_6h' => '3–6h', '6_12h' => '6–12h', 'over_12h' => 'Over 12h', 'none' => 'No time logged'];

    public const PERFORMANCE = ['under_1k' => 'Under 1K views', '1k_5k' => '1K–5K', '5k_10k' => '5K–10K', '10k_50k' => '10K–50K', '50k_100k' => '50K–100K', 'over_100k' => '100K+', 'no_data' => 'No Instagram data'];

    public const GROUPS = ['format' => 'Format', 'duration' => 'Duration', 'edit_time' => 'Edit time', 'performance' => 'Performance', 'editor' => 'Editor', 'client' => 'Client', 'month' => 'Month'];

    public const SORTS = ['published_date', 'title', 'client', 'format', 'duration', 'edit_minutes', 'edit_days', 'shoot_to_post_days', 'views', 'likes', 'engagement', 'editor'];

    private const METRICS = ['views', 'reach', 'likes', 'comments', 'shares', 'saved', 'total_interactions', 'ig_reels_avg_watch_time'];

    /**
     * Every planner video, filtered. Filters: from, to (publish date,
     * YYYY-MM-DD), source (list), format, client, editor (user id or name),
     * status, duration, edit_time, performance (bucket keys), q (title).
     *
     * @param  array<string, mixed>  $f
     * @return Collection<int, array<string, mixed>>
     */
    public static function records(array $f = []): Collection
    {
        $list = fn ($v) => array_values(array_filter(array_map('trim', is_array($v) ? $v : explode(',', (string) $v)), 'strlen'));
        $sources = $list($f['source'] ?? null);
        $q = mb_strtolower(trim((string) ($f['q'] ?? '')));
        $editor = trim((string) ($f['editor'] ?? ''));

        return self::all()->filter(function (array $r) use ($f, $sources, $q, $editor, $list) {
            if ($sources && ! in_array($r['source'], $sources, true)) {
                return false;
            }
            if (! empty($f['from']) && (! $r['published_date'] || $r['published_date'] < $f['from'])) {
                return false;
            }
            if (! empty($f['to']) && (! $r['published_date'] || $r['published_date'] > $f['to'])) {
                return false;
            }
            foreach (['format' => 'format', 'duration' => 'duration_bucket', 'edit_time' => 'edit_bucket', 'performance' => 'performance_bucket', 'status' => 'status'] as $key => $col) {
                if (($want = $list($f[$key] ?? null)) && ! in_array((string) $r[$col], $want, true)) {
                    return false;
                }
            }
            if (! empty($f['client']) && mb_strtolower((string) $r['client']) !== mb_strtolower((string) $f['client'])) {
                return false;
            }
            if ($editor !== '') {
                $match = ctype_digit($editor) ? $r['editor_id'] === (int) $editor : mb_strtolower((string) $r['editor']) === mb_strtolower($editor);
                if (! $match) {
                    return false;
                }
            }
            if ($q !== '' && ! str_contains(mb_strtolower($r['title'].' '.$r['client']), $q)) {
                return false;
            }

            return true;
        })->values();
    }

    /**
     * Totals for one set of records, then the same per segment of each
     * grouping (or only the one asked for).
     *
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    public static function summary(Collection $rows, ?string $only = null): array
    {
        $groups = [];
        foreach (self::GROUPS as $key => $label) {
            if ($only && $only !== $key) {
                continue;
            }
            $col = match ($key) {
                'format' => 'format',
                'duration' => 'duration_bucket',
                'edit_time' => 'edit_bucket',
                'performance' => 'performance_bucket',
                'editor' => 'editor',
                'client' => 'client',
                'month' => 'month',
            };
            $labels = match ($key) {
                'format' => self::formats(),
                'duration' => self::DURATIONS,
                'edit_time' => self::EDIT_TIMES,
                'performance' => self::PERFORMANCE,
                default => [],
            };
            $segments = $rows->groupBy(fn ($r) => (string) ($r[$col] ?? ''))
                ->map(fn (Collection $g, string $k) => ['key' => $k, 'label' => $labels[$k] ?? ($k === '' ? 'None' : $k)] + self::stats($g));

            // Buckets keep their natural order; the rest go biggest first (months newest first).
            $segments = $labels
                ? collect(array_keys($labels))->map(fn ($k) => $segments->get($k))->filter()->values()
                : ($key === 'month' ? $segments->sortKeysDesc()->values() : $segments->sortByDesc('videos')->values());
            $groups[$key] = ['label' => $label, 'segments' => $segments->all()];
        }

        return ['totals' => self::stats($rows), 'groups' => $groups];
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return Collection<int, array<string, mixed>>
     */
    public static function sort(Collection $rows, string $by, bool $desc): Collection
    {
        $by = in_array($by, self::SORTS, true) ? $by : 'published_date';
        $col = ['duration' => 'duration_seconds'][$by] ?? $by;

        // Blanks always last, whichever way it is sorted.
        [$have, $blank] = $rows->partition(fn ($r) => $r[$col] !== null && $r[$col] !== '');
        $have = $have->sortBy(fn ($r) => is_string($r[$col]) ? mb_strtolower($r[$col]) : $r[$col], SORT_REGULAR, $desc);

        return $have->concat($blank)->values();
    }

    /** @return list<string> */
    public static function csvHeader(): array
    {
        return ['ID', 'Title', 'Client', 'Planner', 'Type', 'Type from', 'Status', 'Posted on', 'Shoot date',
            'Duration (s)', 'Duration from', 'Duration bucket', 'Edit minutes', 'Edit time bucket', 'Edit started', 'Edit finished',
            'Edit days', 'Shoot to post (days)', 'Editor', 'Helpers', 'Views', 'Reach', 'Likes', 'Comments', 'Shares', 'Saves',
            'Engagement', 'Avg watch (s)', 'Performance bucket', 'Instagram link', 'Planner link'];
    }

    /** @return list<mixed> */
    public static function csvRow(array $r): array
    {
        return [$r['id'], $r['title'], $r['client'], $r['source_label'], self::formats()[$r['format']] ?? $r['format'], $r['format_from'],
            $r['status'], $r['published_date'], $r['shoot_date'], $r['duration_seconds'], $r['duration_from'],
            self::DURATIONS[$r['duration_bucket']], $r['edit_minutes'], self::EDIT_TIMES[$r['edit_bucket']], $r['edit_started'], $r['edit_finished'],
            $r['edit_days'], $r['shoot_to_post_days'], $r['editor'], implode(', ', $r['helpers']), $r['views'], $r['reach'], $r['likes'],
            $r['comments'], $r['shares'], $r['saves'], $r['engagement'], $r['avg_watch_seconds'], self::PERFORMANCE[$r['performance_bucket']],
            $r['permalink'], $r['planner_url']];
    }

    /** "1h 20m", "45m", or a dash. */
    public static function minutes(?int $m): string
    {
        if (! $m) {
            return '—';
        }

        return $m >= 60 ? intdiv($m, 60).'h'.($m % 60 ? ' '.($m % 60).'m' : '') : $m.'m';
    }

    /** "1:05", "0:42", or a dash. */
    public static function length(?float $s): string
    {
        return $s === null ? '—' : intdiv((int) round($s), 60).':'.str_pad((string) ((int) round($s) % 60), 2, '0', STR_PAD_LEFT);
    }

    // ─────────────────────────────────────────────────────────────────

    /** @param Collection<int, array<string, mixed>> $g */
    private static function stats(Collection $g): array
    {
        $avg = fn (string $col) => ($v = $g->pluck($col)->filter(fn ($x) => $x !== null)) && $v->isNotEmpty() ? $v->avg() : null;
        $views = $g->pluck('views')->filter(fn ($x) => $x !== null)->sort()->values();

        return [
            'videos' => $g->count(),
            'published' => $g->where('is_out', true)->count(),
            'avg_duration_seconds' => ($d = $avg('duration_seconds')) !== null ? round($d, 1) : null,
            'edit_hours' => round($g->sum('edit_minutes') / 60, 1),
            'avg_edit_minutes' => ($e = $g->pluck('edit_minutes')->filter())->isNotEmpty() ? (int) round($e->avg()) : null,
            'avg_edit_days' => ($x = $avg('edit_days')) !== null ? round($x, 1) : null,
            'avg_shoot_to_post_days' => ($x = $avg('shoot_to_post_days')) !== null ? round($x, 1) : null,
            'with_views' => $views->count(),
            'total_views' => $views->isNotEmpty() ? (int) $views->sum() : null,
            'avg_views' => $views->isNotEmpty() ? (int) round($views->avg()) : null,
            'median_views' => $views->isNotEmpty() ? (int) $views->median() : null,
            'avg_engagement' => ($x = $avg('engagement')) !== null ? (int) round($x) : null,
        ];
    }

    /** @return Collection<int, array<string, mixed>> */
    private static function all(): Collection
    {
        // ~1s to build over every planner row, so kept for a few minutes.
        return once(fn () => \Illuminate\Support\Facades\Cache::remember('video-analysis.v3', now()->addMinutes(5), fn () => self::build()));
    }

    private static function build(): Collection
    {
        $users = DB::table('users')->pluck('name', 'id');
        $userKey = DB::table('users')->where('role', '!=', User::ROLE_CLIENT)->get(['id', 'name'])
            ->mapWithKeys(fn ($u) => [mb_strtolower(explode(' ', trim($u->name))[0]) => $u->id]);
        // Planner spellings that are not the person's first name (as CompletedVideos).
        foreach (['nithis' => 'nitis', 'keerthi' => 'keerthivasan'] as $alias => $name) {
            if ($userKey->has($name)) {
                $userKey[$alias] = $userKey[$name];
            }
        }
        $labels = collect(config('notion.databases', []))->map(fn ($d, $k) => $d['label'] ?? ucfirst($k));

        $items = DB::table('content_items')->whereNull('notion_missing_since')->whereIn('content_items.source', ['reel', 'post'])
            ->leftJoin('notion_shoots', 'notion_shoots.id', '=', 'content_items.notion_shoot_id')
            ->get(['content_items.id', 'content_items.source', 'content_items.title', 'content_items.venture', 'content_items.status',
                'content_items.published_date', 'content_items.shoot_date', 'content_items.editor', 'content_items.post_type',
                'content_items.social_media_item_id', 'notion_shoots.shoot_date as notion_shoot_date']);

        // The portal's own links (VideoLinker): a matched post, the take filed on set, the script.
        $videos = DB::table('videos')->whereNotNull('content_item_id')
            ->get(['content_item_id', 'social_media_item_id', 'shoot_video_id', 'shoot_id', 'script_id'])->keyBy('content_item_id');

        // Video type: the tag on the reel's script (Master Data content styles).
        $styleSlugs = DB::table('taxonomy_terms')->where('type', 'content_style')->pluck('slug', 'id');
        $scriptStyle = DB::table('scripts')->whereNotNull('content_style_id')->get(['id', 'content_item_id', 'content_style_id']);
        $styleByScript = $scriptStyle->mapWithKeys(fn ($r) => [$r->id => $styleSlugs[$r->content_style_id] ?? null]);
        $styleByItem = $scriptStyle->whereNotNull('content_item_id')->mapWithKeys(fn ($r) => [$r->content_item_id => $styleSlugs[$r->content_style_id] ?? null]);
        // Scripts with no tag are read: their title, then their text (ContentStyle::fromScript).
        // A reel with no linked script borrows one of its client's with the same title.
        $untaggedScripts = DB::table('scripts')->whereNull('content_style_id')->get(['id', 'content_item_id', 'title', 'client_id']);
        $text = DB::table('script_sections')->whereIn('script_id', $untaggedScripts->pluck('id'))->orderBy('position')
            ->get(['script_id', 'heading', 'body'])->groupBy('script_id')
            ->map(fn ($g) => $g->map(fn ($x) => trim($x->heading.' '.$x->body))->implode(' '));
        $readStyle = $untaggedScripts->mapWithKeys(fn ($r) => [$r->id => ContentStyle::fromScript($r->title, $text[$r->id] ?? '')])->filter();
        $readByItem = $untaggedScripts->whereNotNull('content_item_id')->filter(fn ($r) => isset($readStyle[$r->id]))
            ->mapWithKeys(fn ($r) => [$r->content_item_id => $readStyle[$r->id]]);
        $scriptKey = fn (?string $t) => trim(preg_replace('/[^a-z0-9]+/', ' ', Str::lower(preg_replace('/^[^-–]+[-–]\s*/u', '', (string) $t))));
        $styleByTitle = DB::table('scripts')->get(['id', 'title', 'content_style_id'])
            ->mapWithKeys(fn ($r) => [$scriptKey($r->title) => $r->content_style_id ? ($styleSlugs[$r->content_style_id] ?? null) : ($readStyle[$r->id] ?? null)])
            ->filter(fn ($v, $k) => $v && strlen($k) >= 6);

        // Editing cards and their status history.
        $cards = Todo::query()->where('board', Todo::BOARD_EDITING)->whereNull('parent_id')
            ->whereNotNull('content_item_id')->where('status', '!=', Todo::STATUS_CANCELLED)
            ->with(['updates:id,todo_id,user_id,action,from_status,to_status,created_at'])
            ->get(['id', 'user_id', 'title', 'kind', 'content_item_id', 'status', 'ready_at', 'posted_at'])
            ->groupBy('content_item_id');

        // The last cut uploaded for each card.
        $cutLength = DB::table('review_videos')->whereNotNull('duration')->where('duration', '>', 0)
            ->orderBy('version')->orderBy('id')->get(['todo_id', 'duration'])
            ->mapWithKeys(fn ($r) => [$r->todo_id => (float) $r->duration]);

        // A take's length: by the shoot video linked, or the one shot from the item's script.
        $takeById = DB::table('shoot_videos')->where('seconds', '>', 0)->pluck('seconds', 'id');
        $takeByItem = DB::table('shoot_videos')->join('scripts', 'scripts.id', '=', 'shoot_videos.script_id')
            ->whereNotNull('scripts.content_item_id')->where('shoot_videos.seconds', '>', 0)
            ->orderBy('shoot_videos.id')->get(['scripts.content_item_id', 'shoot_videos.seconds'])
            ->mapWithKeys(fn ($r) => [$r->content_item_id => (int) $r->seconds]);

        // Timesheet editing minutes per title, per person, with first and last day.
        $sheet = [];
        foreach (TimesheetEntry::query()->where('task_type', TimesheetEntry::TASK_EDITING)
            ->where('status', '!=', TimesheetEntry::STATUS_CANCELLED)->get(['user_id', 'task', 'worked_on', 'minutes']) as $e) {
            $k = CompletedVideos::norm($e->task);
            if (strlen($k) < 4) {
                continue;
            }
            $day = substr((string) $e->worked_on, 0, 10);
            $sheet[$k]['m'][$e->user_id] = ($sheet[$k]['m'][$e->user_id] ?? 0) + (int) $e->minutes;
            $sheet[$k]['first'] = min($sheet[$k]['first'] ?? $day, $day);
            $sheet[$k]['last'] = max($sheet[$k]['last'] ?? $day, $day);
        }

        // Instagram: latest lifetime value of each metric per post.
        $mediaIds = $items->pluck('social_media_item_id')->concat($videos->pluck('social_media_item_id'))->filter()->unique()->values();
        $metrics = [];
        foreach ($mediaIds->chunk(500) as $chunk) {
            $latest = SocialInsight::query()->whereIn('social_media_item_id', $chunk->all())->whereIn('metric', self::METRICS)
                ->selectRaw('max(id) as id')->groupBy('social_media_item_id', 'metric')->pluck('id');
            foreach ($latest->chunk(1000) as $ids) {
                foreach (DB::table('social_insights')->whereIn('id', $ids->all())->get(['social_media_item_id', 'metric', 'value']) as $m) {
                    $metrics[$m->social_media_item_id][$m->metric] = $m->value === null ? null : (int) $m->value;
                }
            }
        }
        $media = DB::table('social_media_items')->whereIn('id', $mediaIds->all())->get(['id', 'permalink', 'posted_at', 'media_type', 'media_product_type'])->keyBy('id');

        $finished = CompletedVideos::all()->filter(fn ($v) => $v->item_id)->keyBy('item_id');

        return $items->map(function ($i) use ($users, $userKey, $labels, $videos, $cards, $cutLength, $takeById, $takeByItem, $sheet, $metrics, $media, $finished, $styleByItem, $styleByScript, $readByItem, $readStyle, $styleByTitle, $scriptKey) {
            $mine = $cards->get($i->id, collect());
            $link = $videos->get($i->id);

            // ── Edit timing ──
            $mins = [];
            $started = null;
            $done = null;
            foreach ($mine as $c) {
                $since = null;
                $starter = null;
                foreach ($c->updates as $u) {
                    if ($u->action !== TodoUpdate::STATUS && $u->action !== TodoUpdate::CREATED) {
                        continue;
                    }
                    if ($u->to_status === Todo::STATUS_STARTED) {
                        $started = $started && $started->lte($u->created_at) ? $started : $u->created_at;
                        if ($since === null) {
                            [$since, $starter] = [$u->created_at, (int) $u->user_id];
                        }
                    } elseif ($since !== null) {
                        $mins[$starter] = ($mins[$starter] ?? 0) + (int) $since->diffInMinutes($u->created_at);
                        $since = null;
                    }
                    if ($u->to_status === Todo::STATUS_COMPLETED) {
                        $done = $done && $done->gte($u->created_at) ? $done : $u->created_at;
                    }
                }
                if ($since !== null && $c->status === Todo::STATUS_STARTED) {
                    $mins[$starter] = ($mins[$starter] ?? 0) + (int) $since->diffInMinutes(now());
                }
            }
            $norm = CompletedVideos::norm($i->title);
            $logged = $sheet[$norm] ?? null;
            foreach ($logged['m'] ?? [] as $uid => $m) {
                $mins[(int) $uid] = ($mins[(int) $uid] ?? 0) + $m;
            }
            $ready = $mine->pluck('ready_at')->filter()->max();
            $finishedAt = $ready ? Carbon::parse($ready) : $done;
            if (! $started && $logged) {
                $started = Carbon::parse($logged['first']);
            }
            if (! $finishedAt && $logged && in_array($i->status, CompletedVideos::DONE, true)) {
                $finishedAt = Carbon::parse($logged['last']);
            }

            // ── Editor: most minutes; the finished-videos owner when it has one ──
            arsort($mins);
            $ownerId = $mins && reset($mins) > 0 ? (int) array_key_first($mins) : ($mine->first()?->user_id);
            if (! $ownerId && $i->editor) {
                $ownerId = $userKey[mb_strtolower(explode(' ', trim(explode(',', $i->editor)[0]))[0])] ?? null;
            }
            if ($owned = $finished->get($i->id)) {
                $ownerId = $owned->owner_id;
            }
            $editor = $ownerId ? ($users[$ownerId] ?? null) : null;
            $editor ??= $i->editor ? trim(explode(',', $i->editor)[0]) : null; // a planner name with no portal account
            $helpers = collect(array_keys($mins))->map(fn ($id) => (int) $id)->reject(fn ($id) => $id === (int) $ownerId)
                ->map(fn ($id) => $users[$id] ?? null)->filter()->values()->all();
            $editMinutes = (int) array_sum($mins);

            // ── Duration ──
            $cut = $mine->map(fn ($c) => $cutLength[$c->id] ?? null)->filter()->last();
            $take = $link?->shoot_video_id ? ($takeById[$link->shoot_video_id] ?? null) : null;
            $take ??= $takeByItem[$i->id] ?? null;
            [$seconds, $from] = $cut !== null ? [round($cut, 1), 'cut'] : ($take ? [(float) $take, 'take'] : [null, null]);

            // ── Performance ──
            $mediaId = $i->social_media_item_id ?: $link?->social_media_item_id;
            $m = $mediaId ? ($metrics[$mediaId] ?? []) : [];
            $post = $mediaId ? $media->get($mediaId) : null;
            $views = $m['views'] ?? null;
            $watch = $m['ig_reels_avg_watch_time'] ?? null;

            // Reels only: a Post-planner row counts only when typed Reel.
            if ($i->source !== 'reel' && $i->post_type !== 'Reel') {
                return null;
            }
            $kind = $mine->first()?->kind;

            // ── Format: the video's type ──
            $style = $styleByItem[$i->id] ?? ($link?->script_id ? ($styleByScript[$link->script_id] ?? null) : null);
            $formatFrom = $style ? 'script' : null;
            if (! $style && ($style = $readByItem[$i->id] ?? ($link?->script_id ? ($readStyle[$link->script_id] ?? null) : null) ?? ($styleByTitle[$scriptKey($i->title)] ?? null))) {
                $formatFrom = 'script';
            }
            if (! $style && ($style = ContentStyle::fromTitle($i->title))) {
                $formatFrom = 'title';
            }
            $format = $style ?? 'untagged';

            // ── Dates ──
            // Posted means really out: a card marked posted (not "delivered" to the client),
            // a matched Instagram post, or the planner saying Published. Video Ready,
            // Scheduled, Delivered and not-yet-posted reels are not counted.
            $postedCard = $mine->filter(fn ($c) => $c->posted_at && $c->kind !== Todo::KIND_DELIVERED)->pluck('posted_at')->min();
            $postedAt = $postedCard ? Carbon::parse($postedCard) : ($post?->posted_at ? Carbon::parse($post->posted_at) : null);
            $isOut = $postedAt !== null || $i->status === 'Published';
            if (! $isOut) {
                return null; // only posted videos
            }
            $postDay = $postedAt ?? ($i->published_date ? Carbon::parse($i->published_date) : null);
            $shootDay = $i->notion_shoot_date ?: $i->shoot_date;
            $shootDay = $shootDay ? Carbon::parse($shootDay)->startOfDay() : null;

            return [
                'id' => $i->id,
                'title' => trim((string) $i->title) ?: 'Untitled',
                'client' => $i->venture ?: null,
                'client_id' => TimesheetVenture::clientIdFor($i->venture),
                'source' => $i->source,
                'source_label' => $labels[$i->source] ?? ucfirst((string) $i->source),
                'format' => $format,
                'format_from' => $formatFrom,
                'post_type' => $i->post_type,
                'card_kind' => $kind,
                'status' => $i->status,
                'is_out' => $isOut,
                // The day it was actually posted (card / Instagram), else the planned date.
                'published_date' => $postDay?->toDateString(),
                'month' => $postDay?->format('Y-m'),
                'shoot_date' => $shootDay?->toDateString(),
                'duration_seconds' => $seconds,
                'duration_from' => $from,
                'duration_bucket' => self::durationBucket($seconds),
                'edit_minutes' => $editMinutes,
                'edit_bucket' => self::editBucket($editMinutes),
                'edit_started' => $started?->toDateString(),
                'edit_finished' => $finishedAt?->toDateString(),
                'edit_days' => $started && $finishedAt && $finishedAt->gte($started) ? (int) $started->copy()->startOfDay()->diffInDays($finishedAt->copy()->startOfDay()) : null,
                'shoot_to_post_days' => $shootDay && $postDay && $postDay->gte($shootDay) ? (int) $shootDay->diffInDays($postDay->copy()->startOfDay()) : null,
                'posted_at' => $postDay?->toDateString(),
                'editor_id' => $ownerId ? (int) $ownerId : null,
                'editor' => $editor,
                'helpers' => $helpers,
                'views' => $views,
                'reach' => $m['reach'] ?? null,
                'likes' => $m['likes'] ?? null,
                'comments' => $m['comments'] ?? null,
                'shares' => $m['shares'] ?? null,
                'saves' => $m['saved'] ?? null,
                'engagement' => $m['total_interactions'] ?? null,
                'avg_watch_seconds' => $watch !== null ? round($watch / 1000, 1) : null,
                'performance_bucket' => self::performanceBucket($views),
                'permalink' => $post?->permalink,
                'planner_url' => '/planner?item='.$i->id,
            ];
        })->filter()->values();
    }

    private static function durationBucket(?float $s): string
    {
        return match (true) {
            $s === null => 'unknown',
            $s < 15 => 'under_15',
            $s < 30 => '15_30',
            $s < 60 => '30_60',
            $s < 90 => '60_90',
            default => 'over_90',
        };
    }

    private static function editBucket(int $m): string
    {
        return match (true) {
            $m <= 0 => 'none',
            $m < 60 => 'under_1h',
            $m < 180 => '1_3h',
            $m < 360 => '3_6h',
            $m < 720 => '6_12h',
            default => 'over_12h',
        };
    }

    private static function performanceBucket(?int $v): string
    {
        return match (true) {
            $v === null => 'no_data',
            $v < 1000 => 'under_1k',
            $v < 5000 => '1k_5k',
            $v < 10000 => '5k_10k',
            $v < 50000 => '10k_50k',
            $v < 100000 => '50k_100k',
            default => 'over_100k',
        };
    }
}
