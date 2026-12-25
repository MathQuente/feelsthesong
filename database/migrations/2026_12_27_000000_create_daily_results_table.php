<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Anonymous totals of the daily game, by song: a day changes id when the schedule is rewritten.
    public function up(): void
    {
        Schema::create('daily_results', function (Blueprint $table) {
            $table->id();
            $table->string('category');
            $table->foreignId('song_id')->constrained()->cascadeOnDelete();
            $table->boolean('on_day');
            // The attempt that got it, 1 to 6, or 0 for a round lost.
            $table->unsignedTinyInteger('outcome');
            $table->unsignedBigInteger('total');
            $table->unique(['category', 'song_id', 'on_day', 'outcome']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_results');
    }
};
