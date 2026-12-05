<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * To-dos and editing videos share the todos table, and nothing said which was
 * which -- so every video (and every correction under it) showed up on My
 * To-dos, and plain to-dos showed up on the editing board. `board` says.
 *
 * Backfill: anything that has ever looked like a video is editing -- a post
 * kind, a correction (parent), a Reel Planner item, a ready/post/schedule step.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('todos', function (Blueprint $table) {
            $table->string('board', 16)->default('todo')->after('kind')->index();
        });

        $editingActions = ['posted', 'unposted', 'delivered', 'ready', 'scheduled', 'reassigned'];

        DB::table('todos')
            ->where(fn ($q) => $q->whereIn('kind', ['reel', 'post', 'story', 'youtube', 'delivered'])
                ->orWhereNotNull('parent_id')
                ->orWhereNotNull('content_item_id')
                ->orWhereNotNull('ready_at')
                ->orWhereNotNull('posted_at')
                ->orWhereExists(fn ($s) => $s->select(DB::raw(1))->from('todo_updates')
                    ->whereColumn('todo_updates.todo_id', 'todos.id')
                    ->whereIn('todo_updates.action', $editingActions)))
            ->update(['board' => 'editing']);
    }

    public function down(): void
    {
        Schema::table('todos', function (Blueprint $table) {
            $table->dropIndex(['board']);
            $table->dropColumn('board');
        });
    }
};
