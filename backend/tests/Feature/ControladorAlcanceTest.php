<?php

namespace Tests\Feature;

use App\Models\Asignatura;
use App\Models\AuditLog;
use App\Models\Ambiente;
use App\Models\AsignacionAmbiente;
use App\Models\Carrera;
use App\Models\ControladorExamen;
use App\Models\Estudiante;
use App\Models\Examen;
use App\Models\Facultad;
use App\Models\Habilitacion;
use App\Models\Incidencia;
use App\Models\Ingreso;
use App\Models\NormaExamen;
use App\Models\Rol;
use App\Models\Usuario;
use App\Services\QrTokenService;
use App\Utilities\PasswordHasher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ControladorAlcanceTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $controlador;
    private Examen $examen;
    private Examen $otroExamen;
    private AsignacionAmbiente $salaAsignada;
    private AsignacionAmbiente $otraSala;
    private AsignacionAmbiente $salaOtroExamen;
    private Estudiante $estudianteSalaAsignada;
    private Estudiante $estudianteOtraSala;

    protected function setUp(): void
    {
        parent::setUp();

        $rol = Rol::firstOrCreate(['nombre' => 'CONTROL_INGRESO'], ['descripcion' => 'Control de ingreso']);
        $this->controlador = Usuario::create([
            'nombre' => 'Control',
            'apellido' => 'Prueba',
            'correo' => 'control.alcance@example.com',
            'username' => 'control_alcance',
            'password_hash' => PasswordHasher::hash('Clave123!'),
            'id_rol' => $rol->id_rol,
            'estado' => 'ACTIVO',
        ]);

        $facultad = Facultad::create(['codigo' => 'ALC', 'nombre' => 'Facultad de alcance']);
        $carrera = Carrera::create([
            'codigo' => 'ALC-SIS',
            'nombre' => 'Sistemas',
            'id_facultad' => $facultad->id_facultad,
        ]);
        $asignatura = Asignatura::create(['codigo' => 'ALC-101', 'nombre' => 'Evaluación']);
        $this->examen = Examen::create([
            'id_asignatura' => $asignatura->id_asignatura,
            'nombre' => 'Examen con varias salas',
            'fecha' => '2026-12-15',
            'hora_inicio' => '09:00:00',
            'duracion_minutos' => 90,
            'estado' => 'PROGRAMADO',
        ]);
        $this->otroExamen = Examen::create([
            'id_asignatura' => $asignatura->id_asignatura,
            'nombre' => 'Examen sin asignación',
            'fecha' => '2026-12-16',
            'hora_inicio' => '09:00:00',
            'duracion_minutos' => 90,
            'estado' => 'PROGRAMADO',
        ]);

        $sala = Ambiente::create([
            'codigo' => 'ALC-1',
            'nombre' => 'Aula asignada',
            'capacidad' => 30,
            'estado' => 'DISPONIBLE',
        ]);
        $otraSalaFisica = Ambiente::create([
            'codigo' => 'ALC-2',
            'nombre' => 'Aula de otra persona',
            'capacidad' => 25,
            'estado' => 'DISPONIBLE',
        ]);
        $salaAjena = Ambiente::create([
            'codigo' => 'ALC-3',
            'nombre' => 'Aula de otro examen',
            'capacidad' => 20,
            'estado' => 'DISPONIBLE',
        ]);
        $this->salaAsignada = AsignacionAmbiente::create([
            'id_examen' => $this->examen->id_examen,
            'id_ambiente' => $sala->id_ambiente,
        ]);
        $this->otraSala = AsignacionAmbiente::create([
            'id_examen' => $this->examen->id_examen,
            'id_ambiente' => $otraSalaFisica->id_ambiente,
        ]);
        $this->salaOtroExamen = AsignacionAmbiente::create([
            'id_examen' => $this->otroExamen->id_examen,
            'id_ambiente' => $salaAjena->id_ambiente,
        ]);

        ControladorExamen::create([
            'id_examen' => $this->examen->id_examen,
            'id_usuario' => $this->controlador->id_usuario,
            'id_asignacion_ambiente' => $this->salaAsignada->id_asignacion_ambiente,
        ]);

        $this->estudianteSalaAsignada = $this->crearEstudiante($carrera->id_carrera, '7111001', 'Sala Uno');
        $this->estudianteOtraSala = $this->crearEstudiante($carrera->id_carrera, '7111002', 'Sala Dos');
        Habilitacion::create([
            'id_examen' => $this->examen->id_examen,
            'id_estudiante' => $this->estudianteSalaAsignada->id_estudiante,
            'id_asignacion_ambiente' => $this->salaAsignada->id_asignacion_ambiente,
            'estado' => 'HABILITADO',
        ]);
        Habilitacion::create([
            'id_examen' => $this->examen->id_examen,
            'id_estudiante' => $this->estudianteOtraSala->id_estudiante,
            'id_asignacion_ambiente' => $this->otraSala->id_asignacion_ambiente,
            'estado' => 'HABILITADO',
        ]);

        Incidencia::create([
            'id_estudiante' => $this->estudianteSalaAsignada->id_estudiante,
            'id_examen' => $this->examen->id_examen,
            'id_asignacion_ambiente' => $this->salaAsignada->id_asignacion_ambiente,
            'id_usuario' => $this->controlador->id_usuario,
            'tipo' => 'OTRO',
            'descripcion' => 'Evento en la sala asignada',
            'fecha_hora' => now(),
        ]);
        Incidencia::create([
            'id_estudiante' => $this->estudianteOtraSala->id_estudiante,
            'id_examen' => $this->examen->id_examen,
            'id_asignacion_ambiente' => $this->otraSala->id_asignacion_ambiente,
            'id_usuario' => $this->controlador->id_usuario,
            'tipo' => 'OTRO',
            'descripcion' => 'Evento fuera de alcance',
            'fecha_hora' => now(),
        ]);
    }

    public function test_control_solo_consulta_sus_examenes_salas_y_habilitaciones(): void
    {
        $this->actingAs($this->controlador)
            ->getJson('/api/examenes')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id_examen', $this->examen->id_examen)
            ->assertJsonCount(1, 'data.0.asignaciones_ambiente');

        $this->actingAs($this->controlador)
            ->getJson("/api/examenes/{$this->examen->id_examen}")
            ->assertOk()
            ->assertJsonCount(1, 'asignaciones_ambiente')
            ->assertJsonCount(1, 'habilitaciones')
            ->assertJsonPath('habilitaciones.0.id_estudiante', $this->estudianteSalaAsignada->id_estudiante);

        $this->actingAs($this->controlador)
            ->getJson("/api/examenes/{$this->otroExamen->id_examen}")
            ->assertForbidden();

        $this->actingAs($this->controlador)
            ->getJson('/api/ambientes')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id_ambiente', $this->salaAsignada->id_ambiente);

        $this->actingAs($this->controlador)
            ->getJson("/api/ambientes/{$this->otraSala->id_ambiente}")
            ->assertForbidden();

        $this->actingAs($this->controlador)
            ->getJson('/api/estudiantes')
            ->assertUnprocessable();
        $this->actingAs($this->controlador)
            ->getJson("/api/estudiantes/{$this->estudianteSalaAsignada->id_estudiante}")
            ->assertForbidden();

        NormaExamen::create([
            'id_examen' => $this->examen->id_examen,
            'id_estudiante' => null,
            'tipo' => 'GENERAL',
            'descripcion' => 'Norma general visible en el examen',
            'created_by' => $this->controlador->id_usuario,
        ]);
        NormaExamen::create([
            'id_examen' => $this->examen->id_examen,
            'id_estudiante' => $this->estudianteSalaAsignada->id_estudiante,
            'tipo' => 'PARTICULAR',
            'descripcion' => 'Norma del estudiante de la sala asignada',
            'created_by' => $this->controlador->id_usuario,
        ]);
        NormaExamen::create([
            'id_examen' => $this->examen->id_examen,
            'id_estudiante' => $this->estudianteOtraSala->id_estudiante,
            'tipo' => 'PARTICULAR',
            'descripcion' => 'Norma privada de otra sala',
            'created_by' => $this->controlador->id_usuario,
        ]);

        $this->actingAs($this->controlador)
            ->getJson("/api/examenes/{$this->examen->id_examen}/normas")
            ->assertOk()
            ->assertJsonCount(2)
            ->assertJsonMissing(['descripcion' => 'Norma privada de otra sala']);
    }

    public function test_listados_de_control_incluyen_estudiantes_sin_aula_del_examen_asignado(): void
    {
        $sinAula = $this->crearEstudiante($this->estudianteSalaAsignada->id_carrera, '7111003', 'Sin aula');
        Habilitacion::create([
            'id_examen' => $this->examen->id_examen,
            'id_estudiante' => $sinAula->id_estudiante,
            'id_asignacion_ambiente' => null,
            'estado' => 'HABILITADO',
        ]);
        $this->actingAs($this->controlador);

        foreach (['estudiantes', 'habilitaciones'] as $ruta) {
            $this->getJson("/api/{$ruta}?id_examen={$this->examen->id_examen}")
                ->assertOk()
                ->assertJsonCount(2, 'data')
                ->assertJsonFragment(['id_estudiante' => $this->estudianteSalaAsignada->id_estudiante])
                ->assertJsonFragment(['id_estudiante' => $sinAula->id_estudiante])
                ->assertJsonMissing(['id_estudiante' => $this->estudianteOtraSala->id_estudiante]);

            $this->getJson("/api/{$ruta}?id_examen={$this->otroExamen->id_examen}")->assertForbidden();
        }
        $this->getJson("/api/examenes/{$this->examen->id_examen}/distribucion-aulas")->assertForbidden();
        $this->getJson("/api/examenes/{$this->examen->id_examen}")
            ->assertOk()
            ->assertJsonCount(2, 'habilitaciones')
            ->assertJsonFragment(['id_estudiante' => $this->estudianteSalaAsignada->id_estudiante])
            ->assertJsonFragment(['id_estudiante' => $sinAula->id_estudiante])
            ->assertJsonMissing(['id_estudiante' => $this->estudianteOtraSala->id_estudiante]);
    }

    public function test_control_no_verifica_estudiantes_de_otra_sala_ni_ve_sus_incidencias(): void
    {
        $this->actingAs($this->controlador)
            ->postJson('/api/verificaciones/documento', [
                'tipo' => 'CI',
                'valor' => $this->estudianteOtraSala->ci,
                'examen_id' => $this->examen->id_examen,
                'id_asignacion_ambiente' => $this->salaAsignada->id_asignacion_ambiente,
            ])
            ->assertForbidden()
            ->assertJsonPath('code', 'CONTROL_NO_ASIGNADO');

        $this->actingAs($this->controlador)
            ->postJson('/api/verificaciones/documento', [
                'tipo' => 'CI',
                'valor' => '0000000',
                'examen_id' => $this->examen->id_examen,
                'id_asignacion_ambiente' => $this->otraSala->id_asignacion_ambiente,
            ])
            ->assertForbidden()
            ->assertJsonPath('code', 'CONTROL_NO_ASIGNADO');

        $this->actingAs($this->controlador)
            ->getJson('/api/incidencias')
            ->assertOk()
            ->assertJsonPath('data.0.descripcion', 'Evento en la sala asignada')
            ->assertJsonCount(1, 'data');

        $incidenciaAjena = Incidencia::where('descripcion', 'Evento fuera de alcance')->firstOrFail();
        $this->actingAs($this->controlador)
            ->getJson("/api/incidencias/{$incidenciaAjena->id_incidencia}")
            ->assertForbidden();

        $this->actingAs($this->controlador)
            ->getJson('/api/reportes/examenes')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id_examen', $this->examen->id_examen);

        $this->actingAs($this->controlador)
            ->getJson("/api/reportes/examenes/{$this->examen->id_examen}/asistencia")
            ->assertOk()
            ->assertJsonPath('resumen.habilitados', 1)
            ->assertJsonPath('data.0.id_estudiante', $this->estudianteSalaAsignada->id_estudiante);

        $this->actingAs($this->controlador)
            ->getJson("/api/reportes/examenes/{$this->examen->id_examen}/intentos")
            ->assertOk()
            ->assertJsonPath('resumen.incidencias', 1)
            ->assertJsonCount(1, 'data');
    }

    public function test_control_solo_consulta_y_registra_ingresos_de_su_sala(): void
    {
        $habilitacionOtraSala = Habilitacion::query()
            ->where('id_examen', $this->examen->id_examen)
            ->where('id_estudiante', $this->estudianteOtraSala->id_estudiante)
            ->firstOrFail();

        $this->actingAs($this->controlador)
            ->postJson('/api/ingresos', [
                'id_examen' => $this->examen->id_examen,
                'id_habilitacion' => $habilitacionOtraSala->id_habilitacion,
                'id_asignacion_ambiente' => $this->otraSala->id_asignacion_ambiente,
            ])
            ->assertForbidden()
            ->assertJsonPath('code', 'CONTROL_NO_ASIGNADO');

        $habilitacionSalaAsignada = Habilitacion::query()
            ->where('id_examen', $this->examen->id_examen)
            ->where('id_estudiante', $this->estudianteSalaAsignada->id_estudiante)
            ->firstOrFail();
        $ingresoSalaAsignada = Ingreso::create([
            'id_examen' => $this->examen->id_examen,
            'id_habilitacion' => $habilitacionSalaAsignada->id_habilitacion,
            'id_asignacion_ambiente' => $this->salaAsignada->id_asignacion_ambiente,
            'id_usuario' => $this->controlador->id_usuario,
        ]);
        $ingresoOtraSala = Ingreso::create([
            'id_examen' => $this->examen->id_examen,
            'id_habilitacion' => $habilitacionOtraSala->id_habilitacion,
            'id_asignacion_ambiente' => $this->otraSala->id_asignacion_ambiente,
            'id_usuario' => $this->controlador->id_usuario,
        ]);

        $this->actingAs($this->controlador)
            ->getJson('/api/ingresos')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id_ingreso', $ingresoSalaAsignada->id_ingreso);

        $this->actingAs($this->controlador)
            ->getJson("/api/ingresos/{$ingresoOtraSala->id_ingreso}")
            ->assertForbidden();
    }

    private function crearEstudiante(int $idCarrera, string $ci, string $nombre): Estudiante
    {
        return Estudiante::create([
            'ci' => $ci,
            'nombre' => $nombre,
            'apellido' => 'Estudiante',
            'codigo_universitario' => 'SIS-' . $ci,
            'id_carrera' => $idCarrera,
            'correo' => "{$ci}@example.com",
            'estado' => 'ACTIVO',
        ]);
    }

    public function test_operador_heredado_tiene_el_mismo_alcance_en_todos_los_canales_api(): void
    {
        $this->controlador->update(['id_rol' => Rol::create(['nombre' => 'OPERADOR'])->id_rol]);
        $this->actingAs($this->controlador->fresh());
        $token = app(QrTokenService::class)->generarToken($this->estudianteSalaAsignada->id_estudiante);
        $this->crearFotoAprobadaParaEstudiante($this->estudianteSalaAsignada);

        $this->getJson('/api/examenes')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson("/api/examenes/{$this->otroExamen->id_examen}")->assertForbidden();
        $this->getJson("/api/ingresos?id_examen={$this->otroExamen->id_examen}")->assertForbidden();
        $this->getJson("/api/incidencias?id_examen={$this->otroExamen->id_examen}")->assertForbidden();
        $this->getJson('/api/reportes/general?categoria=examenes')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id_examen', $this->examen->id_examen);
        $this->getJson("/api/reportes/general?categoria=examenes&id_estudiante={$this->estudianteOtraSala->id_estudiante}")
            ->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/reportes/general?categoria=examenes&id_examen={$this->otroExamen->id_examen}")
            ->assertForbidden();

        $casos = [
            [$this->salaAsignada, 200],
            [$this->otraSala, 403],
            [$this->salaOtroExamen, 403],
        ];

        foreach ($casos as [$sala, $estado]) {
            $ambito = [
                'examen_id' => $sala->id_examen,
                'id_asignacion_ambiente' => $sala->id_asignacion_ambiente,
            ];
            $this->postJson('/api/verificaciones/qr', $ambito + ['token' => $token])
                ->assertStatus($estado);
            $this->postJson('/api/verificaciones/documento', $ambito + [
                'tipo' => 'CI',
                'valor' => $this->estudianteSalaAsignada->ci,
            ])->assertStatus($estado);
            $this->postJson('/api/verificaciones/ambiente', [
                'id_examen' => $sala->id_examen,
                'id_asignacion_ambiente' => $sala->id_asignacion_ambiente,
                'id_estudiante' => $this->estudianteSalaAsignada->id_estudiante,
            ])->assertStatus($estado);
            $this->postJson('/api/incidencias', [
                'id_examen' => $sala->id_examen,
                'id_asignacion_ambiente' => $sala->id_asignacion_ambiente,
                'tipo' => 'OTRO',
                'descripcion' => 'Incidencia de prueba de alcance',
            ])->assertStatus($estado === 200 ? 201 : 403);

            if ($estado === 403) {
                $this->postJson('/api/ingresos', array_replace(
                    $this->datosIngreso($this->salaAsignada, $this->estudianteSalaAsignada),
                    ['id_examen' => $sala->id_examen, 'id_asignacion_ambiente' => $sala->id_asignacion_ambiente],
                ))->assertForbidden()->assertJsonPath('code', 'CONTROL_NO_ASIGNADO');
            }
        }

        $this->assertDatabaseCount('ingreso', 0);
        $this->assertDatabaseCount('incidencia', 3);
    }

    public function test_una_asignacion_inconsistente_no_otorga_acceso_al_examen_ni_al_aula(): void
    {
        ControladorExamen::create([
            'id_usuario' => $this->controlador->id_usuario,
            'id_examen' => $this->otroExamen->id_examen,
            'id_asignacion_ambiente' => $this->otraSala->id_asignacion_ambiente,
        ]);

        $this->actingAs($this->controlador)->getJson('/api/examenes')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonCount(1, 'data.0.asignaciones_ambiente');
        $this->getJson("/api/examenes/{$this->otroExamen->id_examen}")->assertForbidden();
        $this->getJson("/api/ambientes/{$this->otraSala->id_ambiente}")->assertForbidden();
    }

    public function test_asignaciones_multiples_persisten_y_operan_tras_recarga_y_reinicio_de_sesion(): void
    {
        $this->asignarControladorDePrueba($this->controlador, $this->otroExamen, $this->salaOtroExamen);
        Habilitacion::create([
            'id_examen' => $this->otroExamen->id_examen,
            'id_estudiante' => $this->estudianteSalaAsignada->id_estudiante,
            'id_asignacion_ambiente' => $this->salaOtroExamen->id_asignacion_ambiente,
            'estado' => 'HABILITADO',
        ]);
        $this->crearFotoAprobadaParaEstudiante($this->estudianteSalaAsignada);

        $sesion = $this->iniciarSesion();
        for ($consulta = 0; $consulta < 2; $consulta++) {
            $this->getJson('/api/examenes', $sesion)->assertOk()
                ->assertJsonCount(2, 'data')
                ->assertJsonPath('data.0.asignaciones_ambiente.0.id_asignacion_ambiente', $this->salaOtroExamen->id_asignacion_ambiente)
                ->assertJsonPath('data.1.asignaciones_ambiente.0.id_asignacion_ambiente', $this->salaAsignada->id_asignacion_ambiente)
                ->assertJsonCount(1, 'data.1.asignaciones_ambiente');
        }
        $this->postJson('/api/logout', [], $sesion)->assertOk();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/examenes', $sesion)->assertUnauthorized();

        $sesion = $this->iniciarSesion();
        $this->getJson('/api/examenes', $sesion)->assertOk()->assertJsonCount(2, 'data');

        foreach ([$this->salaAsignada, $this->salaOtroExamen] as $sala) {
            $this->getJson("/api/examenes/{$sala->id_examen}", $sesion)->assertOk()
                ->assertJsonPath('asignaciones_ambiente.0.id_asignacion_ambiente', $sala->id_asignacion_ambiente);
            $respuesta = $this->postJson('/api/ingresos', $this->datosIngreso($sala, $this->estudianteSalaAsignada) + [
                'id_usuario' => $this->controlador->id_usuario + 1000,
            ], $sesion)->assertCreated();

            $ingreso = Ingreso::findOrFail($respuesta->json('id_ingreso'));
            $this->assertEquals($this->controlador->id_usuario, $ingreso->id_usuario);
            $this->assertEquals($sala->id_examen, $ingreso->id_examen);
            $this->assertEquals($sala->id_asignacion_ambiente, $ingreso->id_asignacion_ambiente);
            $this->assertEquals($sala->id_ambiente, $ingreso->asignacionAmbiente->id_ambiente);

            $auditoria = AuditLog::where('accion', 'REGISTRO_INGRESO_EXAMEN')
                ->where('id_registro', (string) $ingreso->id_ingreso)->sole();
            $this->assertEquals($this->controlador->id_usuario, $auditoria->id_usuario);
            $this->assertSame((int) $sala->id_examen, $auditoria->informacion['id_examen']);
            $this->assertSame((int) $sala->id_asignacion_ambiente, $auditoria->informacion['id_asignacion_ambiente']);
            $this->assertSame((int) $sala->id_ambiente, $auditoria->informacion['id_ambiente']);
        }

        $this->postJson('/api/ingresos', $this->datosIngreso($this->otraSala, $this->estudianteOtraSala), $sesion)
            ->assertForbidden();
        $this->assertDatabaseCount('ingreso', 2);
    }

    public function test_el_cambio_y_el_retiro_de_aula_aplican_con_el_mismo_token(): void
    {
        $this->crearFotoAprobadaParaEstudiante($this->estudianteSalaAsignada);
        $this->crearFotoAprobadaParaEstudiante($this->estudianteOtraSala);
        $sesion = $this->iniciarSesion();
        $datosAulaAnterior = $this->datosIngreso($this->salaAsignada, $this->estudianteSalaAsignada);
        $this->postJson('/api/ingresos', $datosAulaAnterior, $sesion)->assertCreated();

        $asignacion = ControladorExamen::where('id_usuario', $this->controlador->id_usuario)->sole();
        $asignacion->update(['id_asignacion_ambiente' => $this->otraSala->id_asignacion_ambiente]);
        $this->getJson('/api/examenes', $sesion)->assertOk()
            ->assertJsonPath('data.0.asignaciones_ambiente.0.id_asignacion_ambiente', $this->otraSala->id_asignacion_ambiente)
            ->assertJsonCount(1, 'data.0.asignaciones_ambiente');
        $this->postJson('/api/ingresos', $datosAulaAnterior, $sesion)->assertForbidden();
        $this->getJson("/api/ingresos?id_examen={$this->examen->id_examen}", $sesion)
            ->assertOk()->assertJsonCount(0, 'data');
        $datosNuevaAula = $this->datosIngreso($this->otraSala, $this->estudianteOtraSala);
        $this->postJson('/api/ingresos', $datosNuevaAula, $sesion)->assertCreated();

        $asignacion->delete();
        $this->getJson('/api/examenes', $sesion)->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/examenes/{$this->examen->id_examen}", $sesion)->assertForbidden();
        $this->postJson('/api/ingresos', $datosNuevaAula, $sesion)->assertForbidden();
        $this->assertDatabaseCount('ingreso', 2);
    }

    public function test_desactivar_controlador_revoca_sus_tokens_y_bloquea_su_aula(): void
    {
        $sesion = $this->iniciarSesion();
        $this->getJson("/api/examenes/{$this->examen->id_examen}", $sesion)->assertOk();
        $this->controlador->update(['estado' => 'REVOCADO']);
        $this->app['auth']->forgetGuards();

        $this->postJson('/api/ingresos', $this->datosIngreso($this->salaAsignada, $this->estudianteSalaAsignada), $sesion)
            ->assertUnauthorized()->assertJsonPath('message', 'Su cuenta se encuentra inactiva o revocada. Contacte al administrador.');
        $this->assertSame(0, $this->controlador->tokens()->count());
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/examenes', $sesion)->assertUnauthorized();
        $this->assertDatabaseCount('ingreso', 0);
    }

    private function iniciarSesion(): array
    {
        $this->app['auth']->forgetGuards();
        $respuesta = $this->postJson('/api/login', [
            'username' => $this->controlador->username,
            'password' => 'Clave123!',
        ])->assertOk();

        return ['Authorization' => 'Bearer ' . $respuesta->json('token')];
    }

    private function datosIngreso(AsignacionAmbiente $sala, Estudiante $estudiante): array
    {
        return [
            'id_examen' => $sala->id_examen,
            'id_asignacion_ambiente' => $sala->id_asignacion_ambiente,
            'id_habilitacion' => Habilitacion::where('id_examen', $sala->id_examen)
                ->where('id_estudiante', $estudiante->id_estudiante)->sole()->id_habilitacion,
        ];
    }
}
