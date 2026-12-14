<?php

namespace Database\Seeders;

use App\Enums\AccionAuditoria;
use App\Enums\MotivoExpulsion;
use App\Utilities\PasswordHasher;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DatosPruebaSeeder extends Seeder
{
    private const PASSWORD_DEMO = 'Prueba123!';

    public function run(): void
    {
        DB::transaction(function (): void {
            $adminId = DB::table('usuario')
                ->where('username', env('ADMIN_USERNAME', 'admin'))
                ->value('id_usuario');

            if (!$adminId) {
                throw new RuntimeException('Debe existir el administrador antes de cargar los datos de prueba.');
            }

            $roleIds = DB::table('rol')->pluck('id_rol', 'nombre')->all();
            foreach (['DOCENTE', 'CONTROL_INGRESO', 'ESTUDIANTE'] as $roleName) {
                if (!isset($roleIds[$roleName])) {
                    throw new RuntimeException("Falta el rol {$roleName}; ejecute primero AdminSeeder.");
                }
            }

            $facultyIds = [];
            $careerIds = [];
            $subjectIds = [];
            $roomIds = [];

            $faculties = [
                ['codigo' => 'DEMO-FAC-01', 'nombre' => 'Facultad de Tecnología - Prueba'],
                ['codigo' => 'DEMO-FAC-02', 'nombre' => 'Facultad de Ciencias - Prueba'],
                ['codigo' => 'DEMO-FAC-03', 'nombre' => 'Facultad de Humanidades - Prueba'],
                ['codigo' => 'DEMO-FAC-04', 'nombre' => 'Facultad de Economía - Prueba'],
                ['codigo' => 'DEMO-FAC-05', 'nombre' => 'Facultad de Salud - Prueba'],
            ];

            foreach ($faculties as $faculty) {
                $facultyIds[] = $this->upsertId(
                    'facultad',
                    'id_facultad',
                    ['codigo' => $faculty['codigo']],
                    ['nombre' => $faculty['nombre']]
                );
            }

            $careers = [
                'Ingeniería de Sistemas',
                'Ingeniería Informática',
                'Matemáticas',
                'Administración',
                'Bioinformática',
            ];

            foreach ($careers as $index => $careerName) {
                $careerIds[] = $this->upsertId(
                    'carrera',
                    'id_carrera',
                    ['codigo' => sprintf('DEMO-CAR-%02d', $index + 1)],
                    [
                        'id_facultad' => $facultyIds[$index],
                        'nombre' => $careerName . ' - Prueba',
                    ]
                );
            }

            $subjects = [
                ['nombre' => 'Programación I', 'descripcion' => 'Fundamentos de programación para pruebas.'],
                ['nombre' => 'Bases de Datos', 'descripcion' => 'Diseño y consulta de bases de datos para pruebas.'],
                ['nombre' => 'Redes I', 'descripcion' => 'Conceptos de redes y conectividad para pruebas.'],
                ['nombre' => 'Matemática Discreta', 'descripcion' => 'Lógica y estructuras discretas para pruebas.'],
                ['nombre' => 'Estadística', 'descripcion' => 'Análisis estadístico para pruebas.'],
            ];

            foreach ($subjects as $index => $subject) {
                $subjectIds[] = $this->upsertId(
                    'asignatura',
                    'id_asignatura',
                    ['codigo' => sprintf('DEMO-MAT-%02d', $index + 1)],
                    [
                        'nombre' => $subject['nombre'] . ' - Prueba',
                        'descripcion' => $subject['descripcion'],
                    ]
                );

                $this->upsert('carrera_asignatura', [
                    'id_carrera' => $careerIds[$index],
                    'id_asignatura' => $subjectIds[$index],
                ]);
            }

            $rooms = [
                ['codigo' => 'DEMO-A01', 'nombre' => 'Aula de prueba 01', 'ubicacion' => 'Bloque Demo - Piso 1', 'capacidad' => 30],
                ['codigo' => 'DEMO-A02', 'nombre' => 'Aula de prueba 02', 'ubicacion' => 'Bloque Demo - Piso 1', 'capacidad' => 35],
                ['codigo' => 'DEMO-B01', 'nombre' => 'Laboratorio de prueba 01', 'ubicacion' => 'Bloque Demo - Piso 2', 'capacidad' => 25],
                ['codigo' => 'DEMO-B02', 'nombre' => 'Laboratorio de prueba 02', 'ubicacion' => 'Bloque Demo - Piso 2', 'capacidad' => 28],
                ['codigo' => 'DEMO-C01', 'nombre' => 'Sala de prueba 01', 'ubicacion' => 'Bloque Demo - Piso 3', 'capacidad' => 40],
            ];

            foreach ($rooms as $room) {
                $roomIds[] = $this->upsertId(
                    'ambiente',
                    'id_ambiente',
                    ['codigo' => $room['codigo']],
                    [
                        'nombre' => $room['nombre'],
                        'ubicacion' => $room['ubicacion'],
                        'capacidad' => $room['capacidad'],
                        'estado' => 'DISPONIBLE',
                    ]
                );
            }

            $demoUsers = [
                ['username' => 'demo_docente1', 'nombre' => 'Docente', 'apellido' => 'Prueba Uno', 'correo' => 'demo.docente1@prueba.local', 'role' => 'DOCENTE'],
                ['username' => 'demo_docente2', 'nombre' => 'Docente', 'apellido' => 'Prueba Dos', 'correo' => 'demo.docente2@prueba.local', 'role' => 'DOCENTE'],
                ['username' => 'demo_control', 'nombre' => 'Control', 'apellido' => 'Prueba', 'correo' => 'demo.control@prueba.local', 'role' => 'CONTROL_INGRESO'],
                ['username' => 'demo_estudiante1', 'nombre' => 'Estudiante', 'apellido' => 'Prueba Uno', 'correo' => 'demo.estudiante1@prueba.local', 'role' => 'ESTUDIANTE'],
                ['username' => 'demo_estudiante2', 'nombre' => 'Estudiante', 'apellido' => 'Prueba Dos', 'correo' => 'demo.estudiante2@prueba.local', 'role' => 'ESTUDIANTE'],
            ];

            $userIds = [];
            foreach ($demoUsers as $user) {
                $userIds[$user['username']] = $this->upsertId(
                    'usuario',
                    'id_usuario',
                    ['username' => $user['username']],
                    [
                        'nombre' => $user['nombre'],
                        'apellido' => $user['apellido'],
                        'correo' => $user['correo'],
                        'password_hash' => PasswordHasher::hash(self::PASSWORD_DEMO),
                        'id_rol' => $roleIds[$user['role']],
                        'estado' => 'ACTIVO',
                        'deleted_at' => null,
                    ]
                );
            }

            $students = [
                ['ci' => '99000001', 'codigo' => '202600001', 'nombre' => 'Ana', 'apellido' => 'Prueba', 'username' => 'demo_estudiante1'],
                ['ci' => '99000002', 'codigo' => '202600002', 'nombre' => 'Luis', 'apellido' => 'Muestra', 'username' => 'demo_estudiante2'],
                ['ci' => '99000003', 'codigo' => '202600003', 'nombre' => 'María', 'apellido' => 'Demo', 'username' => null],
                ['ci' => '99000004', 'codigo' => '202600004', 'nombre' => 'Pablo', 'apellido' => 'Prueba', 'username' => null],
                ['ci' => '99000005', 'codigo' => '202600005', 'nombre' => 'Camila', 'apellido' => 'Muestra', 'username' => null],
            ];

            $studentIds = [];
            foreach ($students as $index => $student) {
                $studentIds[] = $this->upsertId(
                    'estudiante',
                    'id_estudiante',
                    ['ci' => $student['ci']],
                    [
                        'codigo_universitario' => $student['codigo'],
                        'nombre' => $student['nombre'],
                        'apellido' => $student['apellido'],
                        'correo' => sprintf('estudiante%d@prueba.local', $index + 1),
                        'estado' => 'ACTIVO',
                        'id_carrera' => $careerIds[$index],
                        'id_usuario' => $student['username'] ? $userIds[$student['username']] : null,
                    ]
                );
            }

            // Cada estudiante queda inscrito en las cinco materias demo para probar filtros y perfiles.
            foreach ($studentIds as $studentId) {
                foreach ($subjectIds as $subjectId) {
                    $this->upsert('estudiante_asignatura', [
                        'id_estudiante' => $studentId,
                        'id_asignatura' => $subjectId,
                    ]);
                }
            }

            foreach ($subjectIds as $index => $subjectId) {
                $teacherId = $userIds[$index % 2 === 0 ? 'demo_docente1' : 'demo_docente2'];
                $this->upsert('docente_asignatura', [
                    'id_usuario' => $teacherId,
                    'id_carrera' => $careerIds[$index],
                    'id_asignatura' => $subjectId,
                ], ['fecha_asignacion' => now()->toDateTimeString()]);
            }

            $now = now();
            $examIds = [];
            $assignmentIds = [];
            foreach ($subjectIds as $index => $subjectId) {
                $isActive = $index < 2;
                $teacherId = $userIds[$index % 2 === 0 ? 'demo_docente1' : 'demo_docente2'];
                $startsAt = $isActive
                    ? $now->copy()->subMinutes(30)
                    : $now->copy()->addDays($index - 1)->setTime(9, 0, 0);

                $examIds[] = $this->upsertId(
                    'examen',
                    'id_examen',
                    [
                        'id_asignatura' => $subjectId,
                        'nombre' => sprintf('Examen de prueba %02d', $index + 1),
                    ],
                    [
                        'id_docente' => $teacherId,
                        'fecha' => $startsAt->toDateString(),
                        'hora_inicio' => $startsAt->format('H:i:s'),
                        'duracion_minutos' => 180,
                        'descripcion' => 'Registro de demostración para pruebas locales.',
                        'estado' => $isActive ? 'EN_CURSO' : 'PROGRAMADO',
                        'deleted_at' => null,
                    ]
                );

                $this->upsert('asignacion_ambiente', [
                    'id_examen' => $examIds[$index],
                    'id_ambiente' => $roomIds[$index],
                ]);
                $assignmentIds[] = (int) DB::table('asignacion_ambiente')
                    ->where('id_examen', $examIds[$index])
                    ->where('id_ambiente', $roomIds[$index])
                    ->value('id_asignacion_ambiente');
            }

            $habilitationIds = [];
            foreach ($examIds as $examIndex => $examId) {
                foreach ($studentIds as $studentIndex => $studentId) {
                    $habilitationIds[$examIndex][$studentIndex] = $this->upsertId(
                        'habilitacion',
                        'id_habilitacion',
                        ['id_estudiante' => $studentId, 'id_examen' => $examId],
                        [
                            'estado' => 'HABILITADO',
                            'motivo' => null,
                            'motivo_tipo' => null,
                            'motivo_detalle' => null,
                            'inhabilitado_por' => null,
                            'inhabilitado_at' => null,
                            'id_asignacion_ambiente' => $assignmentIds[$examIndex],
                        ]
                    );
                }
            }

            foreach ($examIds as $index => $examId) {
                $this->upsertId(
                    'regla_examen',
                    'id_regla_examen',
                    ['id_examen' => $examId, 'descripcion' => 'Regla de prueba: presentar identificación vigente.'],
                    ['estado' => 'ACTIVO']
                );

                $teacherId = $userIds[$index % 2 === 0 ? 'demo_docente1' : 'demo_docente2'];
                $isParticular = $index === 4;
                $this->upsertId(
                    'norma_examen',
                    'id_norma_examen',
                    [
                        'id_examen' => $examId,
                        'id_estudiante' => $isParticular ? $studentIds[0] : null,
                        'tipo' => $isParticular ? 'PARTICULAR' : 'GENERAL',
                        'descripcion' => sprintf('Norma demo %02d: mantener el orden durante la evaluación.', $index + 1),
                    ],
                    [
                        'created_by' => $teacherId,
                        'created_at' => $now->toDateTimeString(),
                        'updated_at' => $now->toDateTimeString(),
                    ]
                );
            }

            foreach ($studentIds as $studentIndex => $studentId) {
                $this->upsertId(
                    'regla_individual',
                    'id_regla_individual',
                    [
                        'id_habilitacion' => $habilitationIds[2][$studentIndex],
                        'descripcion' => 'Regla individual demo: tiempo adicional de 15 minutos.',
                    ],
                    ['estado' => 'ACTIVO']
                );
            }

            $controlId = $userIds['demo_control'];
            $reasons = [
                'Documento no coincide con el registro (prueba).',
                'Código universitario ilegible (prueba).',
                'Verificación manual pendiente (prueba).',
                'Intento de lectura QR fallido (prueba).',
                'Estudiante no encontrado en el primer escaneo (prueba).',
            ];

            foreach ($studentIds as $index => $studentId) {
                $this->upsertId(
                    'intento_ingreso',
                    'id_intento',
                    [
                        'id_estudiante' => $studentId,
                        'id_examen' => $examIds[0],
                        'motivo' => $reasons[$index],
                    ],
                    [
                        'id_asignacion_ambiente' => $assignmentIds[0],
                        'id_usuario' => $controlId,
                        'fecha_hora' => $now->copy()->subMinutes(10 - $index)->toDateTimeString(),
                    ]
                );
            }

            $expulsionReasons = array_map(
                fn (MotivoExpulsion $reason) => $reason->value,
                MotivoExpulsion::cases()
            );

            foreach ($studentIds as $index => $studentId) {
                $habilitationId = $habilitationIds[1][$index];
                $ingressId = $this->upsertId(
                    'ingreso',
                    'id_ingreso',
                    ['id_habilitacion' => $habilitationId],
                    [
                        'id_examen' => $examIds[1],
                        'id_asignacion_ambiente' => $assignmentIds[1],
                        'id_usuario' => $controlId,
                        'fecha_hora' => $now->copy()->subMinutes(20 - ($index * 2))->toDateTimeString(),
                        'tipo_ingreso' => 'NORMAL',
                    ]
                );

                $reason = $expulsionReasons[$index % count($expulsionReasons)];
                $expulsionAt = $now->copy()->subMinutes(10 - ($index * 2))->toDateTimeString();
                $expulsionId = $this->upsertId(
                    'expulsion',
                    'id_expulsion',
                    ['id_ingreso' => $ingressId],
                    [
                        'id_usuario' => $controlId,
                        'motivo' => $reason,
                        'fecha_hora' => $expulsionAt,
                    ]
                );

                DB::table('habilitacion')->where('id_habilitacion', $habilitationId)->update(['estado' => 'EXPULSADO']);

                $description = sprintf('Incidencia demo de expulsión: %s.', $reason);
                $this->upsertId(
                    'incidencia',
                    'id_incidencia',
                    [
                        'id_estudiante' => $studentId,
                        'id_examen' => $examIds[1],
                        'tipo' => $reason,
                        'descripcion' => $description,
                    ],
                    [
                        'id_usuario' => $controlId,
                        'fecha_hora' => $expulsionAt,
                        'resolucion' => null,
                        'resuelto_por' => null,
                        'resuelto_at' => null,
                    ]
                );

                $this->upsertId(
                    'audit_logs',
                    'id_audit_log',
                    [
                        'id_usuario' => $controlId,
                        'accion' => AccionAuditoria::REGISTRO_EXPULSION_ESTUDIANTE->value,
                        'entidad' => 'expulsion',
                        'id_registro' => (string) $expulsionId,
                    ],
                    [
                        'fecha_hora' => $expulsionAt,
                        'informacion' => json_encode([
                            'demo' => true,
                            'id_estudiante' => $studentId,
                            'id_examen' => $examIds[1],
                            'id_ingreso' => $ingressId,
                            'motivo' => $reason,
                        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                    ]
                );

                $this->upsertId(
                    'auditoria',
                    'id_auditoria',
                    [
                        'id_usuario' => $controlId,
                        'accion' => 'DEMO_EXPULSION',
                        'entidad' => 'expulsion',
                        'id_registro' => $expulsionId,
                    ],
                    [
                        'fecha_hora' => $expulsionAt,
                        'resultado' => 'PRUEBA',
                        'descripcion' => 'Evento de auditoría generado por DatosPruebaSeeder.',
                    ]
                );
            }
        });

        $this->command?->info('Datos demo cargados. Contraseña de las cuentas demo: ' . self::PASSWORD_DEMO);
    }

    private function upsertId(string $table, string $idColumn, array $identity, array $values): int
    {
        DB::table($table)->updateOrInsert($identity, $values);

        return (int) DB::table($table)->where($identity)->value($idColumn);
    }

    private function upsert(string $table, array $identity, array $values = []): void
    {
        DB::table($table)->updateOrInsert($identity, $values);
    }
}
