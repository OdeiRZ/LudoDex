<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * De qué cuenta de BGG vino cada partida (en minúsculas), para que una importación completa
     * pueda quitar las que se borraron allí sin tocar las de otra cuenta importada. Nula en las
     * anteriores: se rellena al volver a importarlas.
     */
    public function up(): void
    {
        Schema::table('plays', function (Blueprint $table) {
            $table->string('bgg_username')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('plays', function (Blueprint $table) {
            $table->dropColumn('bgg_username');
        });
    }
};
