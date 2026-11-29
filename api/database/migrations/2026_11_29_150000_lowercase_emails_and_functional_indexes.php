<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Emails en minúsculas y únicos sin distinguir mayúsculas. Si ya hubiera dos cuentas que solo
 * difieren en mayúsculas no se toca nada (no se fusionan cuentas solas). Además, índices sobre
 * lower(email) y lower(bgg_username): las búsquedas de amigos usan esas expresiones y el índice
 * plano de la columna no les servía.
 */
return new class extends Migration
{
    public function up(): void
    {
        $duplicates = DB::table('users')->selectRaw('lower(email) as e')->groupByRaw('lower(email)')->havingRaw('count(*) > 1')->exists();

        if (! $duplicates) {
            DB::table('users')->update(['email' => DB::raw('lower(email)')]);
            DB::statement('create unique index users_email_lower_unique on users (lower(email))');
        }

        DB::statement('create index users_bgg_username_lower_index on users (lower(bgg_username))');
    }

    public function down(): void
    {
        DB::statement('drop index if exists users_email_lower_unique');
        DB::statement('drop index if exists users_bgg_username_lower_index');
    }
};
