<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Grupos: una playlist marcada como grupo se inserta en otras. Al insertarla
 * se copian sus ítems adentro de un bloque con su nombre, que se mueve entero
 * y se puede desagrupar.
 *
 * - `playlists.es_grupo`: la playlist es un grupo (va aparte en la barra).
 * - `playlist_bloques`: los bloques de una playlist. Un bloque puede estar
 *   adentro de otro (`padre_id`): un grupo que tenía otro grupo adentro. No
 *   guarda posición: va donde están sus ítems, que siempre quedan seguidos.
 * - `playlist_items.bloque_id`: el bloque más chico donde está el ítem; null,
 *   suelto.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('playlists', function (Blueprint $table) {
            $table->boolean('es_grupo')->default(false)->after('descripcion');
        });

        Schema::create('playlist_bloques', function (Blueprint $table) {
            $table->id();
            $table->foreignId('playlist_id')->constrained()->cascadeOnDelete();
            $table->foreignId('padre_id')->nullable()->constrained('playlist_bloques')->nullOnDelete();
            $table->string('nombre', 100);
            $table->timestamps();
        });

        Schema::table('playlist_items', function (Blueprint $table) {
            $table->foreignId('bloque_id')->nullable()->after('playlist_id')->constrained('playlist_bloques')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('playlist_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('bloque_id');
        });

        Schema::dropIfExists('playlist_bloques');

        Schema::table('playlists', function (Blueprint $table) {
            $table->dropColumn('es_grupo');
        });
    }
};
