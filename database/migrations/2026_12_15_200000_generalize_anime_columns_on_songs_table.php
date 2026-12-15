<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const COLUMNS = ['anime' => 'work', 'anime_aliases' => 'work_aliases', 'anime_year' => 'work_year', 'anime_genre' => 'work_genre'];

    /** What only one category has lives in `details`. */
    private const DETAILS = ['anime_status' => 'status', 'anime_episodes' => 'episodes', 'anime_opening' => 'opening'];

    public function up(): void
    {
        Schema::table('songs', function (Blueprint $table) {
            foreach (self::COLUMNS as $old => $new) {
                $table->renameColumn($old, $new);
            }

            $table->string('category')->default('geral')->index();
            $table->json('details')->nullable();
        });

        foreach (DB::table('songs')->whereNotNull('work')->get() as $song) {
            $details = [];

            foreach (self::DETAILS as $column => $key) {
                $details[$key] = $song->{$column};
            }

            DB::table('songs')->where('id', $song->id)->update(['category' => 'animes', 'details' => json_encode($details, JSON_UNESCAPED_UNICODE)]);
        }

        Schema::table('songs', fn (Blueprint $table) => $table->dropColumn(array_keys(self::DETAILS)));
    }

    public function down(): void
    {
        Schema::table('songs', function (Blueprint $table) {
            foreach (array_keys(self::DETAILS) as $column) {
                $table->string($column)->nullable();
            }
        });

        foreach (DB::table('songs')->where('category', 'animes')->get() as $song) {
            $details = json_decode((string) $song->details, true) ?? [];

            DB::table('songs')->where('id', $song->id)->update(array_map(fn (string $key) => $details[$key] ?? null, self::DETAILS));
        }

        // Data loss on rollback: the old schema has no room for other categories, so
        // their songs and schedules are deleted (import them again afterwards).
        $others = DB::table('songs')->whereNotIn('category', ['geral', 'animes'])->pluck('id');
        DB::table('daily_challenges')->whereIn('song_id', $others)->delete();
        DB::table('songs')->whereIn('id', $others)->delete();

        Schema::table('songs', function (Blueprint $table) {
            $table->dropIndex(['category']);
            $table->dropColumn(['category', 'details']);

            foreach (self::COLUMNS as $old => $new) {
                $table->renameColumn($new, $old);
            }
        });
    }
};
