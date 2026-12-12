<?php

namespace App\Http\Controllers;

use App\Services\Videos\VideoAnalysis;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Video Analysis: every Chakra Planner video, cut by format, duration, edit
 * timing, performance and editor. The numbers are VideoAnalysis's, the same
 * ones the video_analysis MCP tool returns.
 */
class VideoAnalysisController extends Controller
{
    /** The page: a shell the browser fills from data(), so filtering never reloads. */
    public function index(): View
    {
        return view('video-analysis.index', [
            'labels' => [
                'format' => VideoAnalysis::formats(),
                'duration' => VideoAnalysis::DURATIONS,
                'edit_time' => VideoAnalysis::EDIT_TIMES,
                'performance' => VideoAnalysis::PERFORMANCE,
            ],
        ]);
    }

    /**
     * Every posted reel, compact, for the page to filter, group and chart in
     * the browser. Revalidated by ETag, so a repeat visit costs a 304.
     */
    public function data(Request $request): JsonResponse
    {
        $rows = VideoAnalysis::records()->map(fn (array $r) => [
            'id' => $r['id'],
            't' => $r['title'],
            'c' => $r['client'],
            'f' => $r['format'],
            'ff' => $r['format_from'],
            'd' => $r['published_date'],
            'sd' => $r['shoot_date'],
            'dur' => $r['duration_seconds'],
            'df' => $r['duration_from'],
            'db' => $r['duration_bucket'],
            'eb' => $r['edit_bucket'],
            'pb' => $r['performance_bucket'],
            'em' => $r['edit_minutes'],
            'es' => $r['edit_started'],
            'ef' => $r['edit_finished'],
            'ed' => $r['edit_days'],
            'sp' => $r['shoot_to_post_days'],
            'e' => $r['editor'],
            'h' => $r['helpers'],
            'v' => $r['views'],
            'r' => $r['reach'],
            'l' => $r['likes'],
            'cm' => $r['comments'],
            'sh' => $r['shares'],
            'sv' => $r['saves'],
            'en' => $r['engagement'],
            'w' => $r['avg_watch_seconds'],
            'p' => $r['permalink'],
        ])->values();

        $body = json_encode(['rows' => $rows, 'today' => today()->toDateString()], JSON_UNESCAPED_UNICODE);
        $etag = '"'.md5($body).'"';
        $headers = ['ETag' => $etag, 'Cache-Control' => 'private, no-cache'];

        if ($request->header('If-None-Match') === $etag) {
            return new JsonResponse(null, 304, $headers);
        }

        return JsonResponse::fromJsonString($body, 200, $headers);
    }

    public function export(Request $request): StreamedResponse
    {
        [$filters] = $this->filters($request);
        $rows = VideoAnalysis::sort(VideoAnalysis::records($filters), (string) $request->query('sort', 'published_date'), $request->query('dir', 'desc') !== 'asc');
        $name = 'video-analysis-'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // Excel reads UTF-8 (₹, Tamil) only with the BOM
            fputcsv($out, VideoAnalysis::csvHeader());
            foreach ($rows as $r) {
                $line = VideoAnalysis::csvRow($r);
                $line[1] = $this->safe($line[1]);
                $line[2] = $this->safe($line[2]);
                fputcsv($out, $line);
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * The query string as VideoAnalysis filters. `range` is a shortcut:
     * 30 / 90 / 365 days back, `month` (this month), `all`, or `custom`
     * (from / to as given). Default is the last 90 days.
     *
     * @return array{0: array<string, mixed>, 1: ?Carbon, 2: ?Carbon}
     */
    private function filters(Request $request): array
    {
        $data = $request->validate([
            'range' => ['nullable', 'in:30,90,365,month,all,custom'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'source' => ['nullable', 'array'],
            'source.*' => ['string', 'max:20'],
            'format' => ['nullable', 'string', 'max:20'],
            'client' => ['nullable', 'string', 'max:255'],
            'editor' => ['nullable', 'string', 'max:100'],
            'duration' => ['nullable', 'string', 'max:20'],
            'edit_time' => ['nullable', 'string', 'max:20'],
            'performance' => ['nullable', 'string', 'max:20'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $range = $data['range'] ?? '90';
        [$from, $to] = match ($range) {
            'all' => [null, null],
            'month' => [today()->startOfMonth(), today()->endOfMonth()],
            'custom' => [isset($data['from']) ? Carbon::parse($data['from']) : null, isset($data['to']) ? Carbon::parse($data['to']) : null],
            default => [today()->subDays((int) $range - 1), today()],
        };

        $filters = array_filter([
            'from' => $from?->toDateString(),
            'to' => $to?->toDateString(),
            'source' => $data['source'] ?? null,
            'format' => $data['format'] ?? null,
            'client' => $data['client'] ?? null,
            'editor' => $data['editor'] ?? null,
            'duration' => $data['duration'] ?? null,
            'edit_time' => $data['edit_time'] ?? null,
            'performance' => $data['performance'] ?? null,
            'q' => $data['q'] ?? null,
        ], fn ($v) => $v !== null && $v !== '' && $v !== []);

        return [$filters, $from, $to];
    }

    /** A title starting with = + - @ would run as a formula in Excel. */
    private function safe(?string $v): ?string
    {
        return $v !== null && preg_match('/^[=+\-@]/', $v) ? "'".$v : $v;
    }
}
