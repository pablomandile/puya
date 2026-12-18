<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Carpetas de playlists, como en iTunes: «Retiro de enero» agrupa «Sesión 1»,
 * «Sesión 2»... Un solo nivel y sin temas propios. Lo que se habilita en un
 * lugar es la carpeta, y con ella todo lo de adentro.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('carpetas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('nombre');
            $table->timestamps();
        });

        Schema::create('carpeta_lugar', function (Blueprint $table) {
            $table->foreignId('carpeta_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lugar_id')->constrained('lugares')->cascadeOnDelete();
            $table->primary(['carpeta_id', 'lugar_id']);
            $table->index('lugar_id');
        });

        Schema::table('playlists', function (Blueprint $table) {
            // Al borrar la carpeta, sus playlists quedan sueltas: no se pierde nada.
            $table->foreignId('carpeta_id')->nullable()->after('user_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('playlists', function (Blueprint $table) {
            $table->dropConstrainedForeignId('carpeta_id');
        });

        Schema::dropIfExists('carpeta_lugar');
        Schema::dropIfExists('carpetas');
    }
};
