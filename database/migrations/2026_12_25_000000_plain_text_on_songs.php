<?php

use App\Support\PlainText;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('songs')->chunkById(500, function ($songs) {
            foreach ($songs as $song) {
                $changes = [];

                foreach (['title', 'artist', 'album', 'work', 'franchise'] as $column) {
                    if ($song->$column !== null && ($plain = PlainText::clean($song->$column)) !== $song->$column) {
                        $changes[$column] = $plain;
                    }
                }

                // Item by item: cleaning the JSON itself would turn curly quotes into ones that end a string.
                $aliases = json_decode($song->work_aliases ?? 'null', true);

                if (is_array($aliases) && ($plain = array_map(fn ($alias) => is_string($alias) ? PlainText::clean($alias) : $alias, $aliases)) !== $aliases) {
                    $changes['work_aliases'] = json_encode($plain, JSON_UNESCAPED_UNICODE);
                }

                if ($changes !== []) {
                    DB::table('songs')->where('id', $song->id)->update($changes);
                }
            }
        });
    }

    public function down(): void
    {
        // The earlier spellings are not kept.
    }
};
