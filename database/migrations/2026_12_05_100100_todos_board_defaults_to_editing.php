<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;

/* Unmarked rows are videos (see Todo::booted); the column default agrees. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('todos', fn (Blueprint $t) => $t->string('board', 16)->default('editing')->change());
    }

    public function down(): void
    {
        Schema::table('todos', fn (Blueprint $t) => $t->string('board', 16)->default('todo')->change());
    }
};
