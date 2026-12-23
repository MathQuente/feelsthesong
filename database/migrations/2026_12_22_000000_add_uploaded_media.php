<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Songs sent from the admin's computer have no iTunes id. Their clip and cover live in the database,
 * since the server's disk does not survive a restart, and apart from songs so queries stay light.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('songs', fn (Blueprint $table) => $table->unsignedBigInteger('itunes_id')->nullable()->change());

        Schema::create('song_media', function (Blueprint $table) {
            $table->foreignId('song_id')->primary()->constrained()->cascadeOnDelete();
            // Two tokens: the audio address is seen during a round, and must not lead to the cover.
            $table->string('audio_token', 40)->nullable()->unique();
            $table->string('cover_token', 40)->nullable()->unique();
            // Base64: binary parameters do not survive PDO's Postgres driver as strings.
            $table->longText('audio')->nullable();
            $table->longText('cover')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('song_media');
    }
};
