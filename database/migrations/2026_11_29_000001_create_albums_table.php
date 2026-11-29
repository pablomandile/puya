<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('albums', function (Blueprint $table) {
            $table->id();
            $table->string('titulo');
            $table->string('interprete')->nullable();
            /*
             * Título + intérprete normalizados: es lo que agrupa las pistas de un
             * mismo CD cuando se suben de a una. Único para que dos subidas en
             * paralelo no creen el mismo álbum dos veces.
             */
            $table->string('clave')->unique();
            $table->unsignedSmallInteger('anio')->nullable();
            $table->string('genero')->nullable();
            $table->string('portada')->nullable();
            $table->string('portada_origen', 20)->nullable();
            // Le faltaban tags al subirlo: un admin lo tiene que mirar.
            $table->boolean('revisar')->default(false);
            $table->foreignId('subido_por')->nullable()->constrained('users')->nullOnDelete();
            /*
             * La tanda de subida en la que se creó. Junta las pistas de un
             * compilado —cada una con otro intérprete y sin «artista del álbum»—
             * que si no quedarían repartidas en un álbum por tema.
             */
            $table->uuid('lote')->nullable()->index();
            $table->timestamps();

            $table->index(['interprete', 'titulo']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('albums');
    }
};
