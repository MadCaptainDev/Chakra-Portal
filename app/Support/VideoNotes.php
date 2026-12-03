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

        foreach (self::shootVideos($todo->content_item_id, (string) $todo->title, $todo->created_at) as $v) {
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

    /** @return Collection<int, ShootVideo> */
    private static function shootVideos(?int $contentItemId, string $title, ?\DateTimeInterface $near): Collection
    {
        $title = trim($title);
        if (! $contentItemId && $title === '') {
            return collect();
        }

        $at = $near ? \Illuminate\Support\Carbon::instance($near) : now();

        return ShootVideo::query()
            ->whereNotNull('notes')->where('notes', '!=', '')
            ->where(function ($q) use ($contentItemId, $title, $at) {
                if ($contentItemId) {
                    $q->whereIn('script_id', \App\Models\Script::query()->select('id')->where('content_item_id', $contentItemId));
                }
                if ($title !== '') {
                    $q->orWhere(fn ($q) => $q->whereNull('script_id')->where('name', $title)
                        ->whereBetween('created_at', [$at->copy()->subDays(self::NAME_WINDOW_DAYS), $at->copy()->addDays(self::NAME_WINDOW_DAYS)]));
                }
            })
            ->with(['shoot:id,title', 'recordedBy:id,name'])
            ->orderBy('created_at')->orderBy('id')
            ->limit(10)
            ->get();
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
