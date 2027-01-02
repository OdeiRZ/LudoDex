<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * La portada pequeña de BGG (200×150, unos KB). `image_url` es la original, de hasta 3 MB, y se
     * usaba también en las listas, a 56 px. Se rellena al importar; mientras, vale la grande.
     */
    public function up(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->string('thumbnail_url')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->dropColumn('thumbnail_url');
        });
    }
};
