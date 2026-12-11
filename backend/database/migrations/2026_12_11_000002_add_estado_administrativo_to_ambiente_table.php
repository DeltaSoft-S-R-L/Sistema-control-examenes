<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('ambiente', 'estado_administrativo')) {
            Schema::table('ambiente', function (Blueprint $table) {
                $table->string('estado_administrativo', 20)->default('DISPONIBLE');
            });
        }

        DB::table('ambiente')
            ->whereRaw('UPPER(estado) = ?', ['NO_DISPONIBLE'])
            ->update(['estado_administrativo' => 'NO_DISPONIBLE']);
    }

    public function down(): void
    {
        if (Schema::hasColumn('ambiente', 'estado_administrativo')) {
            DB::table('ambiente')->update([
                'estado' => DB::raw('estado_administrativo'),
            ]);
            Schema::table('ambiente', function (Blueprint $table) {
                $table->dropColumn('estado_administrativo');
            });
        }
    }
};
