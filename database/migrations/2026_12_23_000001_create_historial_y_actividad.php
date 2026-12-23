<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dos cosas que se escriben juntas cada vez que alguien cambia algo:
 *
 * - `playlist_cambios`: el historial de cada playlist, para deshacer y
 *   rehacer. Cada cambio guarda cómo estaba la playlist antes y cómo quedó
 *   después (una foto entera: nombre, ítems en orden, desmarcados). Deshacer
 *   vuelve a la foto de antes; rehacer, a la de después.
 *
 * - `actividad`: el registro de quién cambió qué y cuándo, para el
 *   superadmin. Guarda el nombre de lo que se tocó tal como era: si después
 *   se borra o se renombra, el registro se sigue leyendo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('playlist_cambios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('playlist_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('descripcion');
            $table->json('antes');
            $table->json('despues');
            // Deshecho: se puede rehacer. Un cambio nuevo borra los deshechos.
            $table->boolean('deshecho')->default(false);
            $table->timestamps();

            $table->index(['playlist_id', 'deshecho', 'id']);
        });

        Schema::create('actividad', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // playlist, carpeta, script, album, lugar, usuario, nube
            $table->string('sujeto_tipo', 20);
            $table->unsignedBigInteger('sujeto_id')->nullable();
            $table->string('sujeto_nombre');
            $table->string('descripcion', 500);
            $table->timestamp('created_at')->nullable();

            $table->index(['user_id', 'id']);
            $table->index(['sujeto_tipo', 'id']);
            $table->index(['sujeto_tipo', 'sujeto_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('actividad');
        Schema::dropIfExists('playlist_cambios');
    }
};
