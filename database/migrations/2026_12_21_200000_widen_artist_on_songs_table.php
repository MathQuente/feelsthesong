<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Compilations credit every performer, past the 255 characters Postgres allows in a string. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('songs', fn (Blueprint $table) => $table->text('artist')->change());
    }

    public function down(): void
    {
        Schema::table('songs', fn (Blueprint $table) => $table->string('artist')->change());
    }
};
