<?php

namespace App\Console\Commands;

use Closure;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class BaselineSqlMigrations extends Command
{
    protected $signature = 'db:baseline-sql {--dry-run : Muestra las migraciones que se registrarían sin guardar cambios}';

    protected $description = 'Registra las migraciones ya reflejadas en una base inicializada con los scripts SQL';

    public function handle(): int
    {
        if (!$this->esEsquemaSql()) {
            $this->info('No se detectó el esquema SQL del proyecto. No hay migraciones que registrar.');

            return self::SUCCESS;
        }

        $repository = app('migration.repository');
        if (!$repository->repositoryExists() && !$this->option('dry-run')) {
            $repository->createRepository();
        }

        $ejecutadas = $repository->repositoryExists() ? $repository->getRan() : [];
        $porRegistrar = [];

        foreach ($this->migracionesRepresentadasPorElEsquema() as $nombre => $comprobar) {
            if (!in_array($nombre, $ejecutadas, true) && $comprobar()) {
                $porRegistrar[] = $nombre;
            }
        }

        if ($porRegistrar === []) {
            $this->info('No hay migraciones del esquema SQL pendientes de registrar.');

            return self::SUCCESS;
        }

        foreach ($porRegistrar as $nombre) {
            $this->line($nombre);
        }

        if ($this->option('dry-run')) {
            $this->info('No se guardaron cambios.');

            return self::SUCCESS;
        }

        $batch = $repository->getNextBatchNumber();
        foreach ($porRegistrar as $nombre) {
            $repository->log($nombre, $batch);
        }

        $this->info('Migraciones existentes registradas. Ahora puedes ejecutar php artisan migrate.');

        return self::SUCCESS;
    }

    private function esEsquemaSql(): bool
    {
        foreach (['usuario', 'rol', 'estudiante', 'asignatura', 'ambiente', 'examen'] as $tabla) {
            if (!Schema::hasTable($tabla)) {
                return false;
            }
        }

        return true;
    }

    private function migracionesRepresentadasPorElEsquema(): array
    {
        $tablas = fn (array $nombres): Closure => fn (): bool => collect($nombres)
            ->every(fn (string $nombre): bool => Schema::hasTable($nombre));
        $columnas = fn (string $tabla, array $nombres): Closure => fn (): bool => Schema::hasTable($tabla)
            && collect($nombres)->every(fn (string $nombre): bool => Schema::hasColumn($tabla, $nombre));

        return [
            '0001_01_01_000000_create_users_table' => $tablas(['users', 'password_reset_tokens', 'sessions']),
            '0001_01_01_000001_create_cache_table' => $tablas(['cache', 'cache_locks']),
            '0001_01_01_000002_create_jobs_table' => $tablas(['jobs', 'job_batches', 'failed_jobs']),
            '2026_09_22_033504_create_personal_access_tokens_table' => $tablas(['personal_access_tokens']),
            '2026_09_22_090509_create_personal_access_tokens_table' => $tablas(['personal_access_tokens']),
            '2026_09_23_190001_create_rol_table' => $tablas(['rol']),
            '2026_09_23_190002_create_permiso_table' => $tablas(['permiso']),
            '2026_09_23_190003_create_estudiante_table' => $tablas(['estudiante']),
            '2026_09_23_190004_create_asignatura_table' => $tablas(['asignatura']),
            '2026_09_23_190005_create_ambiente_table' => $tablas(['ambiente']),
            '2026_09_23_190006_create_usuario_table' => $tablas(['usuario']),
            '2026_09_23_190007_create_rol_permiso_table' => $tablas(['rol_permiso']),
            '2026_09_23_190008_create_examen_table' => $tablas(['examen']),
            '2026_09_23_190009_create_auditoria_table' => $tablas(['auditoria']),
            '2026_09_23_190010_create_asignacion_ambiente_table' => $tablas(['asignacion_ambiente']),
            '2026_09_23_190011_create_habilitacion_table' => $tablas(['habilitacion']),
            '2026_09_23_190012_create_regla_examen_table' => $tablas(['regla_examen']),
            '2026_09_23_190013_create_regla_individual_table' => $tablas(['regla_individual']),
            '2026_09_23_190014_create_ingreso_table' => $tablas(['ingreso']),
            '2026_09_23_190015_create_intento_ingreso_table' => $tablas(['intento_ingreso']),
            '2026_09_23_190016_create_expulsion_table' => $tablas(['expulsion']),
            '2026_09_23_190017_create_incidencia_table' => $tablas(['incidencia']),
            '2026_10_05_204503_add_carrera_to_estudiantes' => fn (): bool => collect([
                'facultad', 'carrera', 'carrera_asignatura',
            ])->every(fn (string $tabla): bool => Schema::hasTable($tabla))
                && Schema::hasColumn('estudiante', 'id_carrera'),
            '2026_10_05_204509_create_estudiante_asignatura_table' => $tablas(['estudiante_asignatura']),
            '2026_10_10_185724_create_audit_logs_table' => $tablas(['audit_logs']),
            '2026_10_17_000001_create_docente_asignatura_table' => $tablas(['docente_asignatura']),
            '2026_10_19_225828_add_motivos_to_estudiante_examen_table' => $columnas('habilitacion', [
                'motivo_detalle', 'motivo', 'motivo_tipo', 'inhabilitado_por', 'inhabilitado_at',
            ]),
            '2026_10_26_000001_add_soft_deletes_to_usuario_table' => $columnas('usuario', ['deleted_at']),
            '2026_10_26_222444_add_indices_to_estudiante_examen_table' => fn (): bool => Schema::hasIndex(
                'habilitacion',
                'idx_habilitacion_examen_estudiante'
            ) && Schema::hasIndex('habilitacion', 'idx_habilitacion_inhabilitados'),
            '2026_10_27_093700_create_norma_examen_table' => $tablas(['norma_examen']),
            '2026_10_28_132954_create_password_setup_tokens_table' => $tablas(['password_setup_tokens']),
            '2026_11_03_014445_add_id_usuario_to_estudiante_table' => $columnas('estudiante', ['id_usuario']),
            '2026_11_03_043029_add_estudiante_role_to_rol_table' => fn (): bool => Schema::hasTable('rol')
                && DB::table('rol')->where('nombre', 'ESTUDIANTE')->exists(),
            '2026_11_07_155409_make_correo_required_on_estudiante_table' => fn (): bool => $this->columnaEsRequerida(
                'estudiante',
                'correo'
            ),
            '2026_11_08_000001_add_id_asignacion_ambiente_to_habilitacion_table' => fn (): bool => Schema::hasColumn(
                'habilitacion',
                'id_asignacion_ambiente'
            ) && $this->tieneLlaveForanea('habilitacion', 'id_asignacion_ambiente', 'asignacion_ambiente')
                && $this->columnaEsNullable('intento_ingreso', 'id_asignacion_ambiente'),
            '2026_11_09_000001_create_ingreso_examen_view' => fn (): bool => collect(DB::select(
                "SELECT table_name FROM information_schema.views WHERE table_schema = current_schema() AND table_name = 'ingreso_examen'"
            ))->isNotEmpty(),
            '2026_11_10_050511_create_estudiante_foto_table' => $tablas(['estudiante_foto']),
            '2026_11_16_000002_add_deleted_at_to_examen_table' => $columnas('examen', ['deleted_at']),
            '2026_11_29_000001_add_autorizado_por_to_incidencia_table' => $columnas('incidencia', ['autorizado_por']),
            '2026_11_29_000001_add_resolucion_to_incidencia_table' => $columnas('incidencia', [
                'resolucion', 'resuelto_por', 'resuelto_at',
            ]),
            '2026_11_30_000001_add_autorizacion_excepcional_to_ingreso_table' => fn (): bool => $columnas('ingreso', [
                'tipo_ingreso', 'id_audit_log_autorizacion_excepcional',
            ])() && $this->tieneLlaveForanea('ingreso', 'id_audit_log_autorizacion_excepcional', 'audit_logs'),
            '2026_12_10_000001_create_controlador_examen_table' => $tablas(['controlador_examen']),
            '2026_12_10_000002_add_asignacion_ambiente_to_incidencia_table' => fn (): bool => $columnas('incidencia', [
                'id_asignacion_ambiente',
            ])() && Schema::hasIndex('incidencia', 'incidencia_asignacion_ambiente_index')
                && $this->tieneLlaveForanea('incidencia', 'id_asignacion_ambiente', 'asignacion_ambiente'),
            '2026_12_10_000003_add_requiere_foto_to_examen_table' => $columnas('examen', ['requiere_foto']),
            '2026_12_11_000001_create_docente_controlador_table' => $tablas(['docente_controlador']),
            '2026_12_11_000002_add_estado_administrativo_to_ambiente_table' => fn (): bool => $columnas('ambiente', [
                'estado_administrativo',
            ])() && !DB::table('ambiente')->whereRaw('UPPER(estado) = ?', ['NO_DISPONIBLE'])
                ->whereRaw('UPPER(estado_administrativo) <> ?', ['NO_DISPONIBLE'])->exists(),
            '2026_12_11_000004_allow_reuse_deleted_usuario_identifiers' => fn (): bool => Schema::hasIndex(
                'usuario',
                'usuario_correo_activo_unique',
                'unique'
            ) && Schema::hasIndex('usuario', 'usuario_username_activo_unique', 'unique')
                && !Schema::hasIndex('usuario', 'usuario_correo_unique', 'unique')
                && !Schema::hasIndex('usuario', 'usuario_username_unique', 'unique'),
            '2026_12_13_000001_allow_occupied_ambiente_estado' => fn (): bool => DB::getDriverName() === 'pgsql'
                && (bool) DB::selectOne(
                    "SELECT 1 FROM pg_constraint WHERE conrelid = 'ambiente'::regclass AND conname = 'ck_ambiente_estado' AND pg_get_constraintdef(oid) LIKE '%OCUPADO%'"
                ),
            '2026_12_14_000001_add_id_docente_to_examen' => fn (): bool => Schema::hasColumn('examen', 'id_docente')
                && Schema::hasIndex('examen', 'examen_id_docente_id_asignatura_index')
                && $this->tieneLlaveForanea('examen', 'id_docente', 'usuario'),
        ];
    }

    private function columnaEsRequerida(string $tabla, string $columna): bool
    {
        if (!Schema::hasTable($tabla)) {
            return false;
        }

        $definicion = collect(Schema::getColumns($tabla))->firstWhere('name', $columna);

        return $definicion !== null && $definicion['nullable'] === false;
    }

    private function columnaEsNullable(string $tabla, string $columna): bool
    {
        if (!Schema::hasTable($tabla)) {
            return false;
        }

        $definicion = collect(Schema::getColumns($tabla))->firstWhere('name', $columna);

        return $definicion !== null && $definicion['nullable'] === true;
    }

    private function tieneLlaveForanea(string $tabla, string $columna, string $tablaReferenciada): bool
    {
        if (!Schema::hasTable($tabla)) {
            return false;
        }

        return collect(Schema::getForeignKeys($tabla))->contains(
            fn (array $llave): bool => $llave['columns'] === [$columna]
                && $llave['foreign_table'] === $tablaReferenciada
        );
    }
}
