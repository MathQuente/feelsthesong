<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // What a day on air held before it was rebuilt, so a result saved in a browser can follow the song.
    public function up(): void
    {
        Schema::create('retired_days', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('day_id')->unique();
            $table->foreignId('song_id')->index()->constrained()->cascadeOnDelete();
            $table->string('category')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('retired_days');
    }
};
