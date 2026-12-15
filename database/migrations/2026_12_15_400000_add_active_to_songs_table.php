<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // An inactive song stays in the database but is never scheduled or suggested.
    public function up(): void
    {
        Schema::table('songs', fn (Blueprint $table) => $table->boolean('active')->default(true));
    }

    public function down(): void
    {
        Schema::table('songs', fn (Blueprint $table) => $table->dropColumn('active'));
    }
};
