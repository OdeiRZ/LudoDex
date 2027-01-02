<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bgg_imports', function (Blueprint $table) {
            // Lo marca la persona al importar: quitar de su colección lo que ya no esté en BGG.
            $table->boolean('remove_missing')->default(false);
            $table->unsignedInteger('removed_count')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('bgg_imports', function (Blueprint $table) {
            $table->dropColumn(['remove_missing', 'removed_count']);
        });
    }
};
