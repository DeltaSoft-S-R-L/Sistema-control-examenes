<?php

namespace Tests\Feature;

use App\Models\Asignatura;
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
        $salaOtroExamen = AsignacionAmbiente::create([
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

        $this->actingAs($this->controlador)->getJson('/api/estudiantes')->assertForbidden();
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
}
