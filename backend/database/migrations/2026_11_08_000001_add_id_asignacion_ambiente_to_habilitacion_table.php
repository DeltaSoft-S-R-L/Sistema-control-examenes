<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('habilitacion', 'id_asignacion_ambiente')) {
            Schema::table('habilitacion', function (Blueprint $table) {
                $table->unsignedBigInteger('id_asignacion_ambiente')->nullable();
            });
        }

        $tieneLlaveForanea = collect(Schema::getForeignKeys('habilitacion'))
            ->contains(fn (array $llave): bool => $llave['columns'] === ['id_asignacion_ambiente']
                && $llave['foreign_table'] === 'asignacion_ambiente');

        if (!$tieneLlaveForanea) {
            Schema::table('habilitacion', function (Blueprint $table) {
                $table->foreign('id_asignacion_ambiente')
                    ->references('id_asignacion_ambiente')
                    ->on('asignacion_ambiente')
                    ->nullOnDelete();
            });
        }

        $columnaIntento = collect(Schema::getColumns('intento_ingreso'))
            ->firstWhere('name', 'id_asignacion_ambiente');

        if ($columnaIntento && !$columnaIntento['nullable']) {
            Schema::table('intento_ingreso', function (Blueprint $table) {
                $table->unsignedBigInteger('id_asignacion_ambiente')->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        Schema::table('habilitacion', function (Blueprint $table) {
            if (DB::getDriverName() !== 'sqlite') {
                $table->dropForeign(['id_asignacion_ambiente']);
            }
            $table->dropColumn('id_asignacion_ambiente');
        });

        Schema::table('intento_ingreso', function (Blueprint $table) {
            $table->unsignedBigInteger('id_asignacion_ambiente')->nullable(false)->change();
        });
    }
};
