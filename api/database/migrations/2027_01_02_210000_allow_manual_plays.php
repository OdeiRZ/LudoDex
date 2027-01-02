<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Las partidas apuntadas en LudoDex no tienen id de BGG (el índice único admite varios nulos). */
    public function up(): void
    {
        Schema::table('plays', function (Blueprint $table) {
            $table->unsignedInteger('bgg_play_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        DB::table('plays')->whereNull('bgg_play_id')->delete();

        Schema::table('plays', function (Blueprint $table) {
            $table->unsignedInteger('bgg_play_id')->nullable(false)->change();
        });
    }
};
