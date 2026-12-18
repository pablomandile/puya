<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * El rol deja de ser uno por persona: va en cada lugar al que pertenece. En
 * un Centro puede ser coordinador, editor o admin; en un Anexo, siempre
 * coordinador. Lo global (el catálogo, la nube, los lugares, bloquear cuentas)
 * pasa a ser del superadmin.
 *
 * Los datos de antes: los admins pasan a superadmin y siguen siendo admin en
 * sus Centros; los editores, editor en sus Centros; en los Anexos, todos
 * coordinadores.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('superadmin')->default(false)->after('rol');
        });

        Schema::table('lugar_user', function (Blueprint $table) {
            $table->string('rol', 20)->default('coordinador');
        });

        DB::table('users')->where('rol', 'admin')->update(['superadmin' => true]);

        DB::table('lugar_user')
            ->join('users', 'users.id', '=', 'lugar_user.user_id')
            ->join('lugares', 'lugares.id', '=', 'lugar_user.lugar_id')
            ->where('lugares.tipo', 'centro')
            ->update(['lugar_user.rol' => DB::raw('users.rol')]);

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('rol');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('rol', 20)->default('coordinador')->after('estado');
        });

        // El rol más alto que tenía en algún lugar; el superadmin, admin.
        DB::table('users')
            ->whereIn('id', DB::table('lugar_user')->where('rol', 'editor')->select('user_id'))
            ->update(['rol' => 'editor']);
        DB::table('users')
            ->whereIn('id', DB::table('lugar_user')->where('rol', 'admin')->select('user_id'))
            ->update(['rol' => 'admin']);
        DB::table('users')->where('superadmin', true)->update(['rol' => 'admin']);

        Schema::table('lugar_user', function (Blueprint $table) {
            $table->dropColumn('rol');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('superadmin');
        });
    }
};
