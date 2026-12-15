<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('songs', function (Blueprint $table) {
            $table->string('anime')->nullable();
            $table->string('franchise')->nullable();
            $table->json('anime_aliases')->nullable();
            $table->unsignedSmallInteger('anime_year')->nullable();
            $table->string('anime_genre')->nullable();
            $table->string('anime_status')->nullable();
            $table->string('anime_episodes')->nullable();
        });

        Schema::table('daily_challenges', function (Blueprint $table) {
            $table->string('category')->default('geral');
            $table->dropUnique(['date']);
            $table->unique(['category', 'date']);
        });
    }

    public function down(): void
    {
        // One challenge per date again, so the other categories have to go.
        DB::table('daily_challenges')->where('category', '!=', 'geral')->delete();

        Schema::table('daily_challenges', function (Blueprint $table) {
            $table->dropUnique(['category', 'date']);
            $table->unique('date');
            $table->dropColumn('category');
        });

        Schema::table('songs', function (Blueprint $table) {
            $table->dropColumn(['anime', 'franchise', 'anime_aliases', 'anime_year', 'anime_genre', 'anime_status', 'anime_episodes']);
        });
    }
};
