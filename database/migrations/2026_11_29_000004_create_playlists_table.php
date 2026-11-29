<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Las playlists. Todas públicas: cualquiera las ve y las escucha; las edita su
 * dueño o un admin.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('playlists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('nombre');
            $table->text('descripcion')->nullable();
            $table->timestamps();
        });

        /*
         * Cada tema de una playlist tiene id propio (y no es una tabla pivote
         * pista ↔ playlist): así el mismo tema puede estar dos veces, y
         * desmarcar o mover uno no toca al otro.
         */
        Schema::create('playlist_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('playlist_id')->constrained()->cascadeOnDelete();
            $table->foreignId('pista_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('posicion');
            $table->timestamps();

            $table->index(['playlist_id', 'posicion']);
        });

        /*
         * El checkbox de cada fila es de cada oyente: si A desmarca un tema, a
         * B no le cambia nada. Que exista la fila quiere decir «desmarcado».
         */
        Schema::create('items_desmarcados', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('playlist_item_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->primary(['user_id', 'playlist_item_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('items_desmarcados');
        Schema::dropIfExists('playlist_items');
        Schema::dropIfExists('playlists');
    }
};
