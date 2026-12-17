<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Una nota corta en cada pausa, para qué es: «Tiempo para acomodar el
 * micrófono». Al copiar la playlist a un script, pasa a ser el comentario de
 * la pausa.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('playlist_items', function (Blueprint $table) {
            $table->string('pausa_nota', 120)->nullable()->after('pausa_seg');
        });
    }

    public function down(): void
    {
        Schema::table('playlist_items', function (Blueprint $table) {
            $table->dropColumn('pausa_nota');
        });
    }
};
