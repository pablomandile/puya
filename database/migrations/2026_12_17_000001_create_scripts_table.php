<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Los scripts: una o más playlists copiadas en texto, con un comentario por
 * tema y notas, para imprimir o mandar en PDF.
 *
 * Las líneas guardan el texto copiado (título, intérprete, álbum, duración) y
 * no sólo el id de la pista: un script es un documento, y no cambia si después
 * cambia la playlist o se borra algo del catálogo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scripts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('nombre');
            $table->text('notas_inicio')->nullable();
            $table->text('notas_fin')->nullable();
            $table->timestamps();
        });

        Schema::create('script_bloques', function (Blueprint $table) {
            $table->id();
            $table->foreignId('script_id')->constrained()->cascadeOnDelete();
            // De dónde vino; si la playlist se borra, el bloque queda igual.
            $table->foreignId('playlist_id')->nullable()->constrained()->nullOnDelete();
            $table->string('titulo');
            $table->unsignedInteger('posicion');
            $table->timestamps();

            $table->index(['script_id', 'posicion']);
        });

        Schema::create('script_lineas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bloque_id')->constrained('script_bloques')->cascadeOnDelete();
            $table->unsignedInteger('posicion');
            // Para poder escucharla desde el script, mientras siga en el catálogo.
            $table->foreignId('pista_id')->nullable()->constrained()->nullOnDelete();
            $table->string('titulo');
            $table->string('interprete')->nullable();
            $table->string('album')->nullable();
            $table->unsignedInteger('duracion_seg')->nullable();
            $table->text('comentario')->nullable();
            $table->timestamps();

            $table->index(['bloque_id', 'posicion']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('script_lineas');
        Schema::dropIfExists('script_bloques');
        Schema::dropIfExists('scripts');
    }
};
