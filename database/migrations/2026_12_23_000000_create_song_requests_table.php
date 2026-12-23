<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What visitors ask to hear in the game. Nothing here says who asked. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('song_requests', function (Blueprint $table) {
            $table->id();
            $table->string('category', 20);
            $table->string('title', 120);
            $table->string('detail', 120)->nullable();
            $table->string('note', 300)->nullable();
            $table->string('status', 10)->default('new')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('song_requests');
    }
};
