<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * El logo de cada lugar, para reconocerlo de un vistazo. Es la ruta del PNG en
 * el disco local; sin logo se muestra el ícono de siempre.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lugares', function (Blueprint $table) {
            $table->string('logo')->nullable()->after('tipo');
        });
    }

    public function down(): void
    {
        Schema::table('lugares', function (Blueprint $table) {
            $table->dropColumn('logo');
        });
    }
};
