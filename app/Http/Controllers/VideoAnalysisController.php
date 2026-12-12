<?php

namespace App\Http\Controllers;

use App\Services\Videos\VideoAnalysis;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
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
    public function index(Request $request): View
    {
        [$filters, $from, $to] = $this->filters($request);
        $rows = VideoAnalysis::records($filters);
        $group = array_key_exists((string) $request->query('group'), VideoAnalysis::GROUPS) ? (string) $request->query('group') : 'format';
        $sort = (string) $request->query('sort', 'published_date');
        $desc = $request->query('dir', 'desc') !== 'asc';

        $sorted = VideoAnalysis::sort($rows, $sort, $desc);
        $page = LengthAwarePaginator::resolveCurrentPage();
        $records = new LengthAwarePaginator($sorted->forPage($page, 100)->values(), $sorted->count(), 100, $page, [
            'path' => $request->url(),
            'query' => $request->query(),
        ]);

        $summary = VideoAnalysis::summary($rows);
        $all = VideoAnalysis::records();

        return view('video-analysis.index', [
            'filters' => $filters,
            'range' => (string) $request->query('range', '90'),
            'group' => $group,
            'sort' => $sort,
            'desc' => $desc,
            'records' => $records,
            'summary' => $summary,
            // Filter options from every video, so a filter never hides its own choices.
            'clients' => $all->pluck('client')->filter()->unique()->sort(SORT_NATURAL | SORT_FLAG_CASE)->values(),
            'editors' => $all->filter(fn ($r) => $r['editor'])->groupBy('editor')->map(fn ($g) => $g->first()['editor_id'])->sortKeys(),
            'statuses' => $all->pluck('status')->filter()->unique()->sort()->values(),
            'money' => $request->user()->canSeeMoney() && $from && $to ? VideoAnalysis::money($rows, $from, $to) : null,
        ]);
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
            'status' => ['nullable', 'string', 'max:100'],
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
            'status' => $data['status'] ?? null,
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
