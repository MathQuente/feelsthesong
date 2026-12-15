<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // "Songs without a day" and the day counts look up days by song.
    public function up(): void
    {
        Schema::table('daily_challenges', fn (Blueprint $table) => $table->index('song_id'));
    }

    public function down(): void
    {
        Schema::table('daily_challenges', fn (Blueprint $table) => $table->dropIndex(['song_id']));
    }
};
