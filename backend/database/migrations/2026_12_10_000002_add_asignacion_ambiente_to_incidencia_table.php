<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('incidencia', 'id_asignacion_ambiente')) {
            Schema::table('incidencia', function (Blueprint $table) {
                $table->unsignedBigInteger('id_asignacion_ambiente')->nullable();
            });
        }

        if (!Schema::hasIndex('incidencia', 'incidencia_asignacion_ambiente_index')) {
            Schema::table('incidencia', function (Blueprint $table) {
                $table->index('id_asignacion_ambiente', 'incidencia_asignacion_ambiente_index');
            });
        }

        $tieneLlaveForanea = collect(Schema::getForeignKeys('incidencia'))
            ->contains(fn (array $llave): bool => $llave['columns'] === ['id_asignacion_ambiente']
                && $llave['foreign_table'] === 'asignacion_ambiente');

        if (!$tieneLlaveForanea) {
            Schema::table('incidencia', function (Blueprint $table) {
                $table->foreign('id_asignacion_ambiente', 'incidencia_asignacion_ambiente_foreign')
                    ->references('id_asignacion_ambiente')
                    ->on('asignacion_ambiente');
            });
        }
    }

    public function down(): void
    {
        Schema::table('incidencia', function (Blueprint $table) {
            $table->dropForeign('incidencia_asignacion_ambiente_foreign');
            $table->dropIndex('incidencia_asignacion_ambiente_index');
            $table->dropColumn('id_asignacion_ambiente');
        });
    }
};
