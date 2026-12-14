<?php

namespace Tests\Feature\Sprint4;

use App\Models\Ambiente;
use App\Models\AsignacionAmbiente;
use App\Models\Asignatura;
use App\Models\Carrera;
use App\Models\Estudiante;
use App\Models\Examen;
use App\Models\Facultad;
use App\Models\Habilitacion;
use App\Models\Incidencia;
use App\Models\NormaExamen;
use App\Models\ReglaIndividual;
use App\Models\Rol;
use App\Models\Usuario;
use App\Services\CuentaEstudianteService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Support\SQLiteSeguroTestCase;

class EstudianteAjustesFuncionalesTest extends SQLiteSeguroTestCase
{
    private Estudiante $estudiante;
    private Usuario $usuario;
    private Asignatura $asignatura;
    private Ambiente $ambiente;

    protected function setUp(): void
    {
        parent::setUp();

        Rol::firstOrCreate(
            ['nombre' => 'ESTUDIANTE'],
            ['descripcion' => 'Estudiante del sistema']
        );

        $facultad = Facultad::create([
            'codigo' => 'FCYT',
            'nombre' => 'Facultad de Ciencias y Tecnologia',
        ]);

        $carrera = Carrera::create([
            'id_facultad' => $facultad->id_facultad,
            'codigo' => 'SIS',
            'nombre' => 'Ingenieria de Sistemas',
        ]);

        $this->asignatura = Asignatura::create([
            'codigo' => 'TIS401',
            'nombre' => 'Taller de Ingenieria de Software',
            'descripcion' => 'Materia de especialidad',
        ]);
        $this->asignatura->carreras()->attach($carrera->id_carrera);

        $this->ambiente = Ambiente::create([
            'codigo' => 'AUD-691A',
            'nombre' => 'Auditorio 691A',
            'capacidad' => 80,
            'tipo' => 'AUDITORIO',
            'ubicacion' => 'Edificio Nuevo',
            'estado' => 'DISPONIBLE',
        ]);

        $this->estudiante = Estudiante::create([
            'ci' => '76543210',
            'nombre' => 'Lucia',
            'apellido' => 'Vargas',
            'codigo_universitario' => '202600999',
            'correo' => 'lucia.vargas@test.umss.edu',
            'estado' => 'ACTIVO',
            'id_carrera' => $carrera->id_carrera,
        ]);
        $this->estudiante->asignaturas()->attach($this->asignatura->id_asignatura);

        $this->usuario = DB::transaction(function () {
            return app(CuentaEstudianteService::class)->crearCuenta($this->estudiante);
        });
    }

    public function test_estudiante_puede_listar_sus_examenes_con_clasificacion_completa(): void
    {
        Sanctum::actingAs($this->usuario);

        $examenAnterior = Examen::create([
            'id_asignatura' => $this->asignatura->id_asignatura,
            'nombre' => 'Primer Parcial TIS',
            'fecha' => Carbon::now()->subDays(5)->toDateString(),
            'hora_inicio' => '08:00',
            'duracion_minutos' => 90,
            'estado' => 'FINALIZADO',
        ]);

        $examenProximo = Examen::create([
            'id_asignatura' => $this->asignatura->id_asignatura,
            'nombre' => 'Examen Final TIS',
            'fecha' => Carbon::now()->addDays(5)->toDateString(),
            'hora_inicio' => '10:00',
            'duracion_minutos' => 120,
            'estado' => 'PROGRAMADO',
        ]);

        Habilitacion::create([
            'id_estudiante' => $this->estudiante->id_estudiante,
            'id_examen' => $examenAnterior->id_examen,
            'estado' => 'HABILITADO',
        ]);

        Habilitacion::create([
            'id_estudiante' => $this->estudiante->id_estudiante,
            'id_examen' => $examenProximo->id_examen,
            'estado' => 'HABILITADO',
        ]);

        $response = $this->getJson('/api/estudiante/examenes');

        $response->assertOk()
            ->assertJsonStructure([
                'examenes',
                'clasificacion' => ['activos', 'proximos', 'anteriores'],
                'resumen' => ['total', 'activos', 'proximos', 'anteriores', 'con_conflicto'],
            ])
            ->assertJsonPath('resumen.total', 2)
            ->assertJsonPath('resumen.proximos', 1)
            ->assertJsonPath('resumen.anteriores', 1);

        $this->assertEquals($examenProximo->id_examen, $response->json('clasificacion.proximos.0.id_examen'));
        $this->assertEquals($examenAnterior->id_examen, $response->json('clasificacion.anteriores.0.id_examen'));
    }

    public function test_clasifica_el_examen_segun_la_hora_local(): void
    {
        config(['app.exam_timezone' => 'America/La_Paz']);
        Sanctum::actingAs($this->usuario);

        $examen = Examen::create([
            'id_asignatura' => $this->asignatura->id_asignatura,
            'nombre' => 'Examen de madrugada',
            'fecha' => '2026-12-14',
            'hora_inicio' => '01:08',
            'duracion_minutos' => 90,
            'estado' => 'PROGRAMADO',
        ]);
        Habilitacion::create([
            'id_estudiante' => $this->estudiante->id_estudiante,
            'id_examen' => $examen->id_examen,
            'estado' => 'HABILITADO',
        ]);

        foreach (['05:07' => 'PROXIMO', '05:08' => 'ACTIVO', '06:39' => 'ANTERIOR'] as $horaUtc => $categoria) {
            $this->travelTo(Carbon::parse("2026-12-14 {$horaUtc}", 'UTC'));
            $this->getJson('/api/estudiante/examenes')
                ->assertOk()
                ->assertJsonPath('examenes.0.categoria', $categoria);
        }
    }

    public function test_muestra_horarios_ambientes_y_motivo_de_inhabilitacion(): void
    {
        Sanctum::actingAs($this->usuario);

        $examen = Examen::create([
            'id_asignatura' => $this->asignatura->id_asignatura,
            'nombre' => 'Segundo Parcial TIS',
            'fecha' => Carbon::now()->addDays(2)->toDateString(),
            'hora_inicio' => '14:15',
            'duracion_minutos' => 90,
            'estado' => 'PROGRAMADO',
        ]);

        $asigAmbiente = AsignacionAmbiente::create([
            'id_examen' => $examen->id_examen,
            'id_ambiente' => $this->ambiente->id_ambiente,
            'cupo' => 50,
        ]);

        Habilitacion::create([
            'id_estudiante' => $this->estudiante->id_estudiante,
            'id_examen' => $examen->id_examen,
            'id_asignacion_ambiente' => $asigAmbiente->id_asignacion_ambiente,
            'estado' => 'INHABILITADO',
            'motivo' => 'Falta de asistencia previa',
            'motivo_tipo' => 'ADMINISTRATIVO',
            'inhabilitado_at' => Carbon::now()->toDateTimeString(),
        ]);

        $response = $this->getJson('/api/estudiante/examenes');

        $response->assertOk();
        $primerExamen = $response->json('examenes.0');

        $this->assertEquals('14:15', $primerExamen['hora_inicio']);
        $this->assertEquals('15:45', $primerExamen['hora_fin_estimada']);
        $this->assertEquals('INHABILITADO', $primerExamen['estado_habilitacion']);
        $this->assertEquals('Falta de asistencia previa', $primerExamen['motivo_inhabilitacion']);
        $this->assertNotEmpty($primerExamen['ambientes']);
        $this->assertEquals('AUD-691A', $primerExamen['ambientes'][0]['codigo']);
    }

    public function test_detecta_conflictos_de_traslape_de_horario_en_misma_fecha(): void
    {
        Sanctum::actingAs($this->usuario);

        $mismaFecha = Carbon::now()->addDays(3)->toDateString();

        $examen1 = Examen::create([
            'id_asignatura' => $this->asignatura->id_asignatura,
            'nombre' => 'Examen Teorico',
            'fecha' => $mismaFecha,
            'hora_inicio' => '09:00',
            'duracion_minutos' => 90, // Termina 10:30
            'estado' => 'PROGRAMADO',
        ]);

        $examen2 = Examen::create([
            'id_asignatura' => $this->asignatura->id_asignatura,
            'nombre' => 'Examen Practico',
            'fecha' => $mismaFecha,
            'hora_inicio' => '10:00', // Traslapa con examen1 (09:00-10:30)
            'duracion_minutos' => 60,
            'estado' => 'PROGRAMADO',
        ]);

        Habilitacion::create([
            'id_estudiante' => $this->estudiante->id_estudiante,
            'id_examen' => $examen1->id_examen,
            'estado' => 'HABILITADO',
        ]);

        Habilitacion::create([
            'id_estudiante' => $this->estudiante->id_estudiante,
            'id_examen' => $examen2->id_examen,
            'estado' => 'HABILITADO',
        ]);

        $response = $this->getJson('/api/estudiante/examenes');

        $response->assertOk()
            ->assertJsonPath('resumen.con_conflicto', 2);

        $examenes = $response->json('examenes');
        $this->assertTrue($examenes[0]['tiene_conflicto']);
        $this->assertTrue($examenes[1]['tiene_conflicto']);
        $this->assertCount(1, $examenes[0]['conflictos']);

        $examen2->delete();

        $this->getJson('/api/estudiante/examenes')
            ->assertOk()
            ->assertJsonCount(1, 'examenes')
            ->assertJsonPath('examenes.0.id_examen', $examen1->id_examen)
            ->assertJsonPath('examenes.0.tiene_conflicto', false)
            ->assertJsonPath('examenes.0.conflictos', [])
            ->assertJsonPath('resumen.con_conflicto', 0);
    }

    public function test_muestra_incidencias_y_permisos_excepcionales_propios(): void
    {
        Sanctum::actingAs($this->usuario);

        $examen = Examen::create([
            'id_asignatura' => $this->asignatura->id_asignatura,
            'nombre' => 'Examen Con Permisos',
            'fecha' => Carbon::now()->toDateString(),
            'hora_inicio' => '11:00',
            'duracion_minutos' => 90,
            'estado' => 'EN_CURSO',
        ]);

        $hab = Habilitacion::create([
            'id_estudiante' => $this->estudiante->id_estudiante,
            'id_examen' => $examen->id_examen,
            'estado' => 'HABILITADO',
        ]);

        NormaExamen::create([
            'id_examen' => $examen->id_examen,
            'id_estudiante' => $this->estudiante->id_estudiante,
            'tipo' => 'PARTICULAR',
            'categoria' => 'PERMITIDO',
            'titulo' => 'Uso de calculadora cientifica',
            'descripcion' => 'Autorizado por disposicion de jefatura',
            'es_estricta' => false,
            'estado' => 'ACTIVO',
            'created_by' => $this->usuario->id_usuario,
        ]);

        ReglaIndividual::create([
            'id_habilitacion' => $hab->id_habilitacion,
            'descripcion' => 'Tiempo adicional de 15 minutos por discapacidad visual',
            'estado' => 'ACTIVO',
        ]);

        Incidencia::create([
            'id_examen' => $examen->id_examen,
            'id_estudiante' => $this->estudiante->id_estudiante,
            'id_usuario' => $this->usuario->id_usuario,
            'tipo' => 'INTENTO_FRAUDE',
            'descripcion' => 'Uso indebido de notas no autorizadas',
            'fecha_hora' => Carbon::now()->toDateTimeString(),
        ]);

        $response = $this->getJson('/api/estudiante/examenes/' . $examen->id_examen);

        $response->assertOk()
            ->assertJsonPath('examen.id_examen', $examen->id_examen)
            ->assertJsonCount(2, 'examen.permisos_excepcionales')
            ->assertJsonCount(1, 'examen.incidencias')
            ->assertJsonPath('examen.incidencias.0.tipo', 'INTENTO_FRAUDE');
    }

    public function test_usuario_no_estudiante_recibe_error_403(): void
    {
        $rolDocente = Rol::firstOrCreate(
            ['nombre' => 'DOCENTE'],
            ['descripcion' => 'Docente']
        );

        $docente = Usuario::create([
            'nombre' => 'Juan',
            'apellido' => 'Perez',
            'username' => 'juan_docente',
            'correo' => 'juan.docente@test.umss.edu',
            'password_hash' => 'hash123',
            'estado' => 'ACTIVO',
            'id_rol' => $rolDocente->id_rol,
        ]);

        Sanctum::actingAs($docente);

        $response = $this->getJson('/api/estudiante/examenes');
        $response->assertStatus(403);
    }
}
