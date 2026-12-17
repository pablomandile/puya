<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Ingreso con email y contraseña, además de Google, y los roles nuevos:
 * «usuario» pasa a llamarse «coordinador».
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Nula: quien entra con Google no tiene contraseña (si quiere una,
            // la crea con «Olvidé mi contraseña»).
            $table->string('password')->nullable()->after('email_verified_at');
            $table->string('rol', 20)->default('coordinador')->change();
        });

        DB::table('users')->where('rol', 'usuario')->update(['rol' => 'coordinador']);

        /*
         * Hasta acá sólo se entraba con Google: todas las cuentas que existen
         * tienen el email probado. Sin esto, desde ahora el middleware
         * `verified` las mandaría a «Confirmá tu email» — también al admin.
         */
        DB::table('users')->whereNull('email_verified_at')->update(['email_verified_at' => now()]);

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('password_reset_tokens');

        DB::table('users')->where('rol', 'coordinador')->update(['rol' => 'usuario']);

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('password');
            $table->string('rol', 20)->default('usuario')->change();
        });
    }
};
