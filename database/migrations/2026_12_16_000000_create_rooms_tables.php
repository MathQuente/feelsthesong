<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rooms', function (Blueprint $table) {
            $table->id();
            $table->string('code', 6)->unique();
            $table->string('visibility');
            $table->string('category');
            $table->string('genre')->nullable();
            $table->unsignedTinyInteger('rounds');
            $table->unsignedSmallInteger('round_seconds');
            $table->string('status')->default('waiting');
            $table->unsignedBigInteger('host_player_id')->nullable();
            $table->unsignedTinyInteger('current_round')->default(0);
            $table->timestamps();
        });

        Schema::create('room_players', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_id')->constrained()->cascadeOnDelete();
            $table->string('session_key', 40);
            $table->string('nickname', 20);
            $table->unsignedInteger('score')->default(0);
            $table->unsignedTinyInteger('joined_round')->default(1);
            $table->timestamp('left_at')->nullable();
            $table->timestamp('kicked_at')->nullable();
            $table->timestamp('last_seen_at');
            $table->timestamps();
            $table->unique(['room_id', 'session_key']);
        });

        Schema::create('room_rounds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('number');
            $table->foreignId('song_id')->constrained()->cascadeOnDelete();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();
            $table->unique(['room_id', 'number']);
        });

        Schema::create('room_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_round_id')->constrained()->cascadeOnDelete();
            $table->foreignId('room_player_id')->constrained()->cascadeOnDelete();
            $table->json('guesses');
            $table->string('status');
            $table->unsignedInteger('points')->default(0);
            $table->timestamps();
            $table->unique(['room_round_id', 'room_player_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('room_answers');
        Schema::dropIfExists('room_rounds');
        Schema::dropIfExists('room_players');
        Schema::dropIfExists('rooms');
    }
};
