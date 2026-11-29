<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Álbumes que viven en la nube (OneDrive por rclone) y se traen al servidor
 * para escucharlos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fuentes', function (Blueprint $table) {
            $table->id();
            $table->string('nombre');
            // rclone: un remoto con carpeta («onedrive:Tarpa»). local: una carpeta
            // del disco, como la de OneDrive que sincroniza Windows en desarrollo.
            $table->string('tipo', 20)->default('rclone');
            $table->string('ruta', 1024);
            $table->timestamps();
        });

        Schema::table('albums', function (Blueprint $table) {
            // null = subido a mano desde la web.
            $table->foreignId('fuente_id')->nullable()->after('id')->constrained('fuentes')->cascadeOnDelete();
            // La carpeta del CD dentro de la fuente.
            $table->text('ruta_en_nube')->nullable()->after('fuente_id');
        });

        Schema::table('pistas', function (Blueprint $table) {
            // Dónde está el audio. Una pista subida a mano está sólo en el
            // servidor; una importada, en la nube y —cuando se trae— también acá.
            $table->boolean('en_server')->default(true)->after('archivo');
            $table->boolean('en_nube')->default(false)->after('en_server');
            $table->text('ruta_en_nube')->nullable()->after('en_nube');
            // Cuándo se leyeron sus tags. Una importada de la nube nace sin leer:
            // la pantalla los va leyendo de a pocos.
            $table->timestamp('tags_leidos_en')->nullable()->after('tags');
        });
    }

    public function down(): void
    {
        Schema::table('pistas', function (Blueprint $table) {
            $table->dropColumn(['en_server', 'en_nube', 'ruta_en_nube', 'tags_leidos_en']);
        });

        Schema::table('albums', function (Blueprint $table) {
            $table->dropConstrainedForeignId('fuente_id');
            $table->dropColumn('ruta_en_nube');
        });

        Schema::dropIfExists('fuentes');
    }
};
