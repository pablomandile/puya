<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Las pausas: un ítem de la playlist sin audio, con la duración que se elija.
 * Un ítem es un tema (pista_id) o una pausa (pausa_seg).
 *
 * En los scripts la pausa se copia como una línea más, marcada con es_pausa.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('playlist_items', function (Blueprint $table) {
            $table->unsignedBigInteger('pista_id')->nullable()->change();
            $table->unsignedSmallInteger('pausa_seg')->nullable()->after('pista_id');
        });

        Schema::table('script_lineas', function (Blueprint $table) {
            $table->boolean('es_pausa')->default(false)->after('pista_id');
        });
    }

    public function down(): void
    {
        Schema::table('script_lineas', function (Blueprint $table) {
            $table->dropColumn('es_pausa');
        });

        DB::table('playlist_items')->whereNull('pista_id')->delete();

        Schema::table('playlist_items', function (Blueprint $table) {
            $table->dropColumn('pausa_seg');
            $table->unsignedBigInteger('pista_id')->nullable(false)->change();
        });
    }
};
