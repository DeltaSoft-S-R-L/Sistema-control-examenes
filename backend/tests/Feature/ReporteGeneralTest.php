<?php

namespace Tests\Feature;

use App\Models\Ambiente;
use App\Models\AsignacionAmbiente;
use App\Models\Asignatura;
use App\Models\Carrera;
use App\Models\Estudiante;
use App\Models\Examen;
use App\Models\Facultad;
use App\Models\Habilitacion;
use App\Models\Ingreso;
use App\Models\Rol;
use App\Models\Usuario;
use App\Utilities\PasswordHasher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ReporteGeneralTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $operador;
    private string $token;
    private Estudiante $estudiante;
    private Examen $examen;
    private Habilitacion $habilitacion;
    private AsignacionAmbiente $asignacion;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-11-29 12:00:00'));

        $rol = Rol::create(['nombre' => 'CONTROL_INGRESO', 'descripcion' => 'Control de ingreso']);
        $this->operador = Usuario::create([
            'nombre' => 'Mario', 'apellido' => 'Control', 'correo' => 'mario.control@test.bo',
            'username' => 'mario_control', 'password_hash' => PasswordHasher::hash('Clave123!'),
            'id_rol' => $rol->id_rol, 'estado' => 'ACTIVO',
        ]);
        $this->token = $this->operador->createToken('reporte-general')->plainTextToken;

        $facultad = Facultad::create(['codigo' => 'F-REP', 'nombre' => 'Facultad de Reportes']);
        $carrera = Carrera::create(['codigo' => 'C-REP', 'nombre' => 'Carrera de Reportes', 'id_facultad' => $facultad->id_facultad]);
        $asignatura = Asignatura::create(['codigo' => 'A-REP', 'nombre' => 'Materia de Reportes', 'descripcion' => 'Pruebas de reportes']);
        $this->estudiante = Estudiante::create([
            'ci' => '7000001', 'nombre' => 'Ana', 'apellido' => 'Prueba', 'codigo_universitario' => 'SIS70001',
            'id_carrera' => $carrera->id_carrera, 'correo' => 'ana.reporte@test.bo', 'estado' => 'ACTIVO',
        ]);
        $this->examen = Examen::create([
            'id_asignatura' => $asignatura->id_asignatura, 'nombre' => 'Examen General', 'fecha' => '2026-11-29',
            'hora_inicio' => '09:00:00', 'duracion_minutos' => 90, 'estado' => 'PROGRAMADO',
        ]);
        $this->habilitacion = Habilitacion::create([
            'id_estudiante' => $this->estudiante->id_estudiante, 'id_examen' => $this->examen->id_examen, 'estado' => 'HABILITADO',
        ]);
        $ambiente = Ambiente::create(['codigo' => 'A-REP', 'nombre' => 'Aula de reportes', 'ubicacion' => 'Bloque A', 'capacidad' => 30, 'estado' => 'DISPONIBLE']);
        $this->asignacion = AsignacionAmbiente::create(['id_examen' => $this->examen->id_examen, 'id_ambiente' => $ambiente->id_ambiente]);
        $this->habilitacion->update(['id_asignacion_ambiente' => $this->asignacion->id_asignacion_ambiente]);
        $this->asignarControladorDePrueba($this->operador, $this->examen, $this->asignacion);
    }

    public function test_registro_excepcional_persiste_autorizador_y_auditoria_y_se_filtra(): void
    {
        $this->withHeaders($this->headers())->postJson('/api/incidencias', [
            'id_examen' => $this->examen->id_examen,
            'id_estudiante' => $this->estudiante->id_estudiante,
            'id_asignacion_ambiente' => $this->asignacion->id_asignacion_ambiente,
            'tipo' => 'INGRESO_CONDICIONAL',
            'descripcion' => 'Se autorizó el ingreso por regularización documental.',
            'autorizado_por' => 'María Salvatierra, Jefa de Carrera',
        ])->assertCreated()->assertJsonPath('autorizado_por', 'María Salvatierra, Jefa de Carrera');

        $this->assertDatabaseHas('audit_logs', [
            'accion' => 'REGISTRO_AUTORIZACION_EXCEPCIONAL',
            'entidad' => 'incidencia',
        ]);

        $this->withHeaders($this->headers())->getJson('/api/reportes/general?' . http_build_query([
            'categoria' => 'excepciones',
            'id_examen' => $this->examen->id_examen,
            'fecha_desde' => '2026-11-29',
            'fecha_hasta' => '2026-11-29',
            'buscar_estudiante' => 'SIS70001',
        ]))->assertOk()
            ->assertJsonPath('resumen.total_registros', 1)
            ->assertJsonPath('data.0.estudiante_nombre', 'Ana')
            ->assertJsonPath('data.0.autorizado_por', 'María Salvatierra, Jefa de Carrera')
            ->assertJsonPath('data.0.operador_nombre', 'Mario')
            ->assertJsonPath('data.0.descripcion', 'Se autorizó el ingreso por regularización documental.');
    }

    public function test_reporte_general_de_ingresos_filtra_tipo_examen_y_estudiante(): void
    {
        Ingreso::create([
            'id_examen' => $this->examen->id_examen,
            'id_habilitacion' => $this->habilitacion->id_habilitacion,
            'id_asignacion_ambiente' => $this->asignacion->id_asignacion_ambiente,
            'id_usuario' => $this->operador->id_usuario,
        ]);

        $query = http_build_query([
            'categoria' => 'ingresos',
            'id_examen' => $this->examen->id_examen,
            'fecha_desde' => '2026-11-29',
            'fecha_hasta' => '2026-11-29',
            'buscar_estudiante' => 'Ana',
            'tipo_ingreso' => 'EN_SALA',
        ]);

        $this->withHeaders($this->headers())->getJson('/api/reportes/general?' . $query)
            ->assertOk()
            ->assertJsonPath('resumen.total_registros', 1)
            ->assertJsonPath('data.0.tipo_ingreso', 'EN_SALA')
            ->assertJsonPath('data.0.codigo_universitario', 'SIS70001');
    }

    public function test_reporte_de_asistencia_filtra_estado_y_resume_examenes(): void
    {
        Ingreso::create([
            'id_examen' => $this->examen->id_examen,
            'id_habilitacion' => $this->habilitacion->id_habilitacion,
            'id_asignacion_ambiente' => $this->asignacion->id_asignacion_ambiente,
            'id_usuario' => $this->operador->id_usuario,
        ]);

        $this->withHeaders($this->headers())->getJson('/api/reportes/general?' . http_build_query([
            'categoria' => 'asistencia',
            'id_examen' => $this->examen->id_examen,
            'fecha_desde' => '2026-11-29',
            'fecha_hasta' => '2026-11-29',
            'buscar_estudiante' => 'Ana',
            'tipo_ingreso' => 'EN_SALA',
        ]))->assertOk()
            ->assertJsonPath('resumen.total_registros', 1)
            ->assertJsonPath('data.0.asistencia', 'PRESENTE')
            ->assertJsonPath('data.0.ambiente', 'Aula de reportes');

        $this->withHeaders($this->headers())->getJson('/api/reportes/general?categoria=examenes&id_examen=' . $this->examen->id_examen)
            ->assertOk()
            ->assertJsonPath('data.0.habilitados', 1)
            ->assertJsonPath('data.0.incidencias', 0);
    }

    public function test_ingreso_condicional_exige_estudiante_y_autoridad(): void
    {
        $payload = ['id_examen' => $this->examen->id_examen, 'tipo' => 'INGRESO_CONDICIONAL', 'descripcion' => 'Autorización de excepción.'];

        $this->withHeaders($this->headers())->postJson('/api/incidencias', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['id_estudiante', 'autorizado_por']);
    }

    private function headers(): array
    {
        return ['Authorization' => "Bearer {$this->token}", 'Accept' => 'application/json'];
    }
}
