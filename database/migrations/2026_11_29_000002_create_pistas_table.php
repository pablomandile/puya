<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pistas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('album_id')->constrained()->cascadeOnDelete();
            $table->string('titulo');
            $table->string('interprete')->nullable();
            $table->string('compositor')->nullable();
            $table->unsignedSmallInteger('numero')->nullable();
            $table->unsignedSmallInteger('disco')->nullable();
            $table->unsignedSmallInteger('anio')->nullable();
            $table->string('genero')->nullable();
            $table->unsignedInteger('duracion_seg')->nullable();
            $table->unsignedInteger('bitrate')->nullable();
            $table->unsignedBigInteger('tamanio');
            // Ruta en el disco local (storage/app/private), fuera del docroot.
            $table->string('archivo');
            $table->string('nombre_original');
            // sha1 del archivo: detecta el mismo MP3 subido dos veces al mismo álbum.
            $table->char('hash', 40);
            // Todos los tags tal como vinieron en el MP3, para el panel «Información».
            $table->json('tags')->nullable();
            $table->timestamp('tags_editados_en')->nullable();
            $table->timestamps();

            $table->unique(['album_id', 'hash']);
            $table->index(['album_id', 'disco', 'numero']);
            $table->index('titulo');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pistas');
    }
};
