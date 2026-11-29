<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Los tokens de los enlaces públicos pasan de guardarse en claro a guardarse como sha256: quien
 * leyera la base de datos o una copia de seguridad no podría reconstruir los enlaces vigentes.
 * Los enlaces ya compartidos siguen valiendo (se busca por el hash del token de la URL).
 * Los de 43 caracteres son los tokens en claro; los de 64, ya hasheados.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('share_links')->whereRaw('length(token) = 43')->get(['id', 'token']) as $link) {
            DB::table('share_links')->where('id', $link->id)->update(['token' => hash('sha256', $link->token)]);
        }
    }

    public function down(): void
    {
        // No reversible: el token en claro ya no existe.
    }
};
