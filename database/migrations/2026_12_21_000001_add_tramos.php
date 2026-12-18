<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Un tema de una playlist (o de un script) puede ser sólo un tramo del archivo:
 * desde_seg / hasta_seg. Así se corta un tema en partes para poner una pausa en
 * el medio, sin tocar el MP3. Null es «desde el principio» o «hasta el final»:
 * un tema entero queda igual que siempre.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('playlist_items', function (Blueprint $table) {
            $table->unsignedInteger('desde_seg')->nullable()->after('pista_id');
            $table->unsignedInteger('hasta_seg')->nullable()->after('desde_seg');
        });

        Schema::table('script_lineas', function (Blueprint $table) {
            $table->unsignedInteger('desde_seg')->nullable()->after('pista_id');
            $table->unsignedInteger('hasta_seg')->nullable()->after('desde_seg');
        });
    }

    public function down(): void
    {
        Schema::table('script_lineas', function (Blueprint $table) {
            $table->dropColumn(['desde_seg', 'hasta_seg']);
        });

        Schema::table('playlist_items', function (Blueprint $table) {
            $table->dropColumn(['desde_seg', 'hasta_seg']);
        });
    }
};
