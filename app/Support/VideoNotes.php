<?php

namespace App\Support;

use App\Models\ShootVideo;
use App\Models\Todo;
use Illuminate\Support\Collection;

/**
 * The notes an editor must see for one video: what the crew wrote against
 * the video on the shoot ("change my voice", "two hooks, ask Annamalai")
 * and anything typed on the to-do itself.
 *
 * A shoot video belongs to a planner item through the script it was shot
 * from (scripts.content_item_id). Videos filed without a script are matched
 * by name, only near the time the editing card was made, so an old "Test"
 * on some other shoot never turns up on today's card.
 */
class VideoNotes
{
    /** How far either side of the card a by-name shoot video may be. */
    private const NAME_WINDOW_DAYS = 45;

    /**
     * @return list<array{text: string, from: string, by: ?string, at: ?string, shoot: ?string}>
     */
    public static function forTodo(Todo $todo): array
    {
        $notes = [];

        if (filled($todo->notes)) {
            $notes[] = [
                'text' => trim((string) $todo->notes),
                'from' => 'todo',
                'by' => null,
                'at' => $todo->created_at?->toIso8601String(),
                'shoot' => null,
            ];
        }

        foreach (self::shootVideos($todo->content_item_id, (string) $todo->title, $todo->created_at, $todo->client_id) as $v) {
            $notes[] = self::shootNote($v);
        }

        return $notes;
    }

    /**
     * For a planner item (the Planner's side peek).
     *
     * @return list<array{text: string, from: string, by: ?string, at: ?string, shoot: ?string}>
     */
    public static function forItem(int $contentItemId, ?string $title): array
    {
        $notes = self::shootVideos($contentItemId, (string) $title, null)->map(fn (ShootVideo $v) => self::shootNote($v))->all();

        $todoNotes = Todo::query()->where('content_item_id', $contentItemId)->whereNull('parent_id')
            ->whereNotNull('notes')->where('notes', '!=', '')->latest('id')->limit(3)->get(['id', 'notes', 'created_at']);
        foreach ($todoNotes as $t) {
            $notes[] = ['text' => trim((string) $t->notes), 'from' => 'todo', 'by' => null, 'at' => $t->created_at?->toIso8601String(), 'shoot' => null];
        }

        return array_values($notes);
    }

    /**
     * The notes as text, so a reading can be matched to them: a note added
     * or changed after the editor said "seen" makes them unseen again.
     *
     * @param  list<array{text: string}>  $notes
     */
    public static function fingerprint(array $notes): ?string
    {
        return $notes === [] ? null : sha1(implode("\n\u{1F}", array_map(fn ($n) => trim((string) $n['text']), $notes)));
    }

    /** Notes are on this video and its editor has not confirmed reading these ones. */
    public static function unseen(Todo $todo, ?array $notes = null): bool
    {
        $print = self::fingerprint($notes ?? self::forTodo($todo));

        return $print !== null && $todo->notes_seen_hash !== $print;
    }

    /**
     * Before starting, the editor must say they read the notes -- but only
     * where the screen has the button: the web board (my.editing.*), and
     * Chakra Planner from 1.0.11. Older apps and the mobile app have no
     * button, so they are not stopped.
     */
    public static function startNeedsSeen(\Illuminate\Http\Request $request): bool
    {
        $version = (string) $request->header('X-Planner-Version');
        if ($version !== '') {
            return version_compare($version, '1.0.11', '>=');
        }

        return $request->routeIs('my.editing.*');
    }

    /** @return Collection<int, ShootVideo> */
    private static function shootVideos(?int $contentItemId, string $title, ?\DateTimeInterface $near, ?int $clientId = null): Collection
    {
        $title = trim($title);
        if (! $contentItemId && $title === '') {
            return collect();
        }

        $at = $near ? \Illuminate\Support\Carbon::instance($near) : now();

        $byScript = $contentItemId
            ? ShootVideo::query()
                ->whereNotNull('notes')->where('notes', '!=', '')
                ->whereIn('script_id', \App\Models\Script::query()->select('id')->where('content_item_id', $contentItemId))
                ->with(['shoot:id,title', 'recordedBy:id,name'])
                ->get()
            : collect();

        // Videos filed on the shoot without a script carry whatever name the crew typed
        // ("TPC -  Patella luxation"), and the editing card is named from the planner
        // ("TPC - Patella Luxation"). Compare the two loosely, only within the window and,
        // when the card's client is known, only on that client's shoots.
        $key = self::nameKey($title);
        $byName = $key === ''
            ? collect()
            : ShootVideo::query()
                ->whereNotNull('notes')->where('notes', '!=', '')
                ->whereNull('script_id')
                ->whereBetween('created_at', [$at->copy()->subDays(self::NAME_WINDOW_DAYS), $at->copy()->addDays(self::NAME_WINDOW_DAYS)])
                ->when($clientId, fn ($q) => $q->whereHas('shoot', fn ($s) => $s->whereNull('client_id')->orWhere('client_id', $clientId)))
                ->with(['shoot:id,title', 'recordedBy:id,name'])
                ->get()
                ->filter(fn (ShootVideo $v) => self::nameKey((string) $v->name) === $key);

        return $byScript->merge($byName)->unique('id')
            ->sortBy([['created_at', 'asc'], ['id', 'asc']])
            ->take(10)
            ->values();
    }

    /**
     * A video's name reduced to its words: case, spacing and punctuation dropped, and a
     * short client tag in front ("TPC - ", "SVA – ") taken off, so the crew's name for a
     * video and the planner's name for it compare equal.
     */
    public static function nameKey(string $name): string
    {
        $name = mb_strtolower(trim($name));
        $name = preg_replace('/^[^\-–—:|]{1,20}\s+[\-–—:|]\s+/u', '', $name) ?? $name;
        $name = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $name) ?? $name;

        return trim($name);
    }

    /** @return array{text: string, from: string, by: ?string, at: ?string, shoot: ?string} */
    private static function shootNote(ShootVideo $v): array
    {
        return [
            'text' => trim((string) $v->notes),
            'from' => 'shoot',
            'by' => $v->recordedBy?->name,
            'at' => $v->created_at?->toIso8601String(),
            'shoot' => $v->shoot?->title,
        ];
    }
}
