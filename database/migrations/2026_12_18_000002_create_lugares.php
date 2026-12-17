<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Los lugares (Centros y Anexos) y qué se ve en cada uno. Una persona ve lo
 * habilitado en todos sus lugares; los admins ven todo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lugares', function (Blueprint $table) {
            $table->id();
            $table->string('nombre')->unique();
            $table->string('tipo', 10)->index();
            $table->timestamps();
        });

        Schema::create('lugar_user', function (Blueprint $table) {
            $table->foreignId('lugar_id')->constrained('lugares')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['lugar_id', 'user_id']);
            $table->index('user_id');
        });

        Schema::create('album_lugar', function (Blueprint $table) {
            $table->foreignId('album_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lugar_id')->constrained('lugares')->cascadeOnDelete();
            $table->primary(['album_id', 'lugar_id']);
            $table->index('lugar_id');
        });

        Schema::create('lugar_playlist', function (Blueprint $table) {
            $table->foreignId('lugar_id')->constrained('lugares')->cascadeOnDelete();
            $table->foreignId('playlist_id')->constrained()->cascadeOnDelete();
            $table->primary(['lugar_id', 'playlist_id']);
            $table->index('playlist_id');
        });

        Schema::create('lugar_script', function (Blueprint $table) {
            $table->foreignId('lugar_id')->constrained('lugares')->cascadeOnDelete();
            $table->foreignId('script_id')->constrained()->cascadeOnDelete();
            $table->primary(['lugar_id', 'script_id']);
            $table->index('script_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lugar_script');
        Schema::dropIfExists('lugar_playlist');
        Schema::dropIfExists('album_lugar');
        Schema::dropIfExists('lugar_user');
        Schema::dropIfExists('lugares');
    }
};
