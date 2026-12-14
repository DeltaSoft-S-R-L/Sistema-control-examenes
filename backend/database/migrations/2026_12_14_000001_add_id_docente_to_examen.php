<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('examen', 'id_docente')) {
            Schema::table('examen', function (Blueprint $table) {
                $table->foreignId('id_docente')->nullable()->constrained('usuario', 'id_usuario')->nullOnDelete();
            });
        }

        $tieneLlaveForanea = collect(Schema::getForeignKeys('examen'))
            ->contains(fn (array $llave): bool => $llave['columns'] === ['id_docente']
                && $llave['foreign_table'] === 'usuario');

        if (!$tieneLlaveForanea) {
            Schema::table('examen', function (Blueprint $table) {
                $table->foreign('id_docente')->references('id_usuario')->on('usuario')->nullOnDelete();
            });
        }

        if (!Schema::hasIndex('examen', 'examen_id_docente_id_asignatura_index')) {
            Schema::table('examen', function (Blueprint $table) {
                $table->index(['id_docente', 'id_asignatura']);
            });
        }

        $creaciones = DB::table('audit_logs')
            ->where('entidad', 'examen')->where('accion', 'CREADO')
            ->select('id_registro', 'id_usuario')
            ->unionAll(DB::table('auditoria')
                ->where('entidad', 'EXAMEN')->where('accion', 'CREACION')->where('resultado', 'EXITO')
                ->selectRaw('CAST(id_registro AS varchar) AS id_registro, id_usuario'));

        $propietarios = DB::query()->fromSub($creaciones, 'creaciones')
            ->whereNotNull('id_usuario')
            ->groupBy('id_registro')
            ->havingRaw('COUNT(DISTINCT id_usuario) = 1')
            ->selectRaw('id_registro, MIN(id_usuario) AS id_docente');

        $docenteDelExamen = DB::query()->fromSub($propietarios, 'propietarios')
            ->join('usuario', 'usuario.id_usuario', '=', 'propietarios.id_docente')
            ->join('rol', 'rol.id_rol', '=', 'usuario.id_rol')
            ->where('rol.nombre', 'DOCENTE')
            ->whereNull('usuario.deleted_at')
            ->whereRaw('propietarios.id_registro = CAST(examen.id_examen AS varchar)')
            ->select('propietarios.id_docente');

        DB::update(
            "UPDATE examen SET id_docente = ({$docenteDelExamen->toSql()})",
            $docenteDelExamen->getBindings()
        );
    }

    public function down(): void
    {
        Schema::table('examen', function (Blueprint $table) {
            $table->dropIndex(['id_docente', 'id_asignatura']);
            $table->dropConstrainedForeignId('id_docente');
        });
    }
};
