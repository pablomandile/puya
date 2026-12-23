<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lo que alimenta las estadísticas de uso que ve el superadmin.
 *
 * - `escuchas`: cada vez que suena un tema, quién, desde qué lugar, de qué
 *   playlist (si venía de una) y cuántos segundos se escucharon de verdad.
 *   El reproductor la va actualizando mientras suena (`clave`, un uuid del
 *   navegador): si se cierra la pestaña, se pierden como mucho unos segundos.
 *
 * - `visitas`: un renglón por persona, lugar y día en que entró, con la hora
 *   de la primera y la última vez que se la vio ese día.
 *
 * - `actividad.lugar_id`: desde dónde se hizo cada cambio.
 *
 * Si se borra un tema, un álbum, una playlist o un lugar, lo que se escuchó
 * sigue contando en las horas de cada persona (las columnas quedan en null).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('escuchas', function (Blueprint $table) {
            $table->id();
            $table->uuid('clave')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lugar_id')->nullable()->constrained('lugares')->nullOnDelete();
            $table->foreignId('pista_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('album_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('playlist_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('segundos')->default(0);
            $table->timestamps();

            $table->index('created_at');
            $table->index(['user_id', 'created_at']);
            $table->index(['lugar_id', 'created_at']);
        });

        Schema::create('visitas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lugar_id')->nullable()->constrained('lugares')->nullOnDelete();
            // El día en la hora de Argentina (la app guarda todo en UTC).
            $table->date('fecha');
            $table->timestamp('primera');
            $table->timestamp('ultima');

            $table->index(['fecha', 'user_id']);
            $table->index(['user_id', 'fecha', 'lugar_id']);
        });

        Schema::table('actividad', function (Blueprint $table) {
            $table->foreignId('lugar_id')->nullable()->after('user_id')->constrained('lugares')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('actividad', function (Blueprint $table) {
            $table->dropConstrainedForeignId('lugar_id');
        });

        Schema::dropIfExists('visitas');
        Schema::dropIfExists('escuchas');
    }
};
