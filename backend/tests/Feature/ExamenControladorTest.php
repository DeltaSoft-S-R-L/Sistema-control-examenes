<?php

namespace Tests\Feature;

use App\Models\Asignatura;
use App\Models\Ambiente;
use App\Models\AsignacionAmbiente;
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
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ExamenControladorTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $docente;
    private Usuario $docenteAjeno;
    private Usuario $admin;
    private Usuario $controlador;
    private Usuario $controladorAlterno;
    private Usuario $estudiante;
    private Examen $examen;
    private AsignacionAmbiente $asignacionAmbiente;
    private AsignacionAmbiente $asignacionAmbienteAlterna;

    protected function setUp(): void
    {
        parent::setUp();

        $rolDocente = Rol::firstOrCreate(['nombre' => 'DOCENTE'], ['descripcion' => 'Docente']);
        $rolAdmin = Rol::firstOrCreate(['nombre' => 'ADMINISTRADOR'], ['descripcion' => 'Administrador']);
        $rolControl = Rol::firstOrCreate(['nombre' => 'CONTROL_INGRESO'], ['descripcion' => 'Control de ingreso']);
        $rolEstudiante = Rol::firstOrCreate(['nombre' => 'ESTUDIANTE'], ['descripcion' => 'Estudiante']);
        $this->docente = $this->crearUsuario('docente', $rolDocente);
        $this->docenteAjeno = $this->crearUsuario('docente-ajeno', $rolDocente);
        $this->admin = $this->crearUsuario('admin', $rolAdmin);
        $this->controlador = $this->crearUsuario('controlador', $rolControl);
        $this->controladorAlterno = $this->crearUsuario('controlador-alterno', $rolControl);
        $this->estudiante = $this->crearUsuario('estudiante', $rolEstudiante);

        $facultad = Facultad::create(['codigo' => 'FCT', 'nombre' => 'Facultad de prueba']);
        $carrera = Carrera::create([
            'codigo' => 'SIS',
            'nombre' => 'Sistemas',
            'id_facultad' => $facultad->id_facultad,
        ]);
        $asignatura = Asignatura::create(['codigo' => 'SIS-101', 'nombre' => 'Programación']);
        DB::table('carrera_asignatura')->insert([
            'id_carrera' => $carrera->id_carrera,
            'id_asignatura' => $asignatura->id_asignatura,
        ]);
        DB::table('docente_asignatura')->insert([
            'id_usuario' => $this->docente->id_usuario,
            'id_carrera' => $carrera->id_carrera,
            'id_asignatura' => $asignatura->id_asignatura,
        ]);
        DB::table('docente_controlador')->insert([
            ['id_docente' => $this->docente->id_usuario, 'id_controlador' => $this->controlador->id_usuario],
            ['id_docente' => $this->docente->id_usuario, 'id_controlador' => $this->controladorAlterno->id_usuario],
        ]);
        $this->examen = Examen::create([
            'id_asignatura' => $asignatura->id_asignatura,
            'nombre' => 'Parcial de prueba',
            'fecha' => '2026-12-15',
            'hora_inicio' => '09:00:00',
            'duracion_minutos' => 90,
            'estado' => 'PROGRAMADO',
        ]);
        $this->examen->forceFill(['id_docente' => $this->docente->id_usuario])->save();
        $ambiente = Ambiente::create([
            'codigo' => 'T05-A1',
            'nombre' => 'Aula de prueba 1',
            'capacidad' => 30,
            'estado' => 'DISPONIBLE',
        ]);
        $ambienteAlterno = Ambiente::create([
            'codigo' => 'T05-A2',
            'nombre' => 'Aula de prueba 2',
            'capacidad' => 25,
            'estado' => 'DISPONIBLE',
        ]);
        $this->asignacionAmbiente = AsignacionAmbiente::create([
            'id_examen' => $this->examen->id_examen,
            'id_ambiente' => $ambiente->id_ambiente,
        ]);
        $this->asignacionAmbienteAlterna = AsignacionAmbiente::create([
            'id_examen' => $this->examen->id_examen,
            'id_ambiente' => $ambienteAlterno->id_ambiente,
        ]);
    }

    public function test_docente_consulta_candidatos_y_gestiona_asignaciones_del_examen(): void
    {
        $this->actingAs($this->docente)
            ->getJson("/api/examenes/{$this->examen->id_examen}/controladores/candidatos")
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->actingAs($this->docente)
            ->getJson("/api/examenes/{$this->examen->id_examen}/controladores")
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $respuesta = $this->actingAs($this->docente)->postJson(
            "/api/examenes/{$this->examen->id_examen}/controladores",
            [
                'id_usuario' => $this->controlador->id_usuario,
                'id_asignacion_ambiente' => $this->asignacionAmbiente->id_asignacion_ambiente,
            ]
        )->assertCreated()
            ->assertJsonPath('asignacion.usuario.id_usuario', $this->controlador->id_usuario);

        $idAsignacion = $respuesta->json('asignacion.id_controlador_examen');
        $this->assertDatabaseHas('controlador_examen', [
            'id_controlador_examen' => $idAsignacion,
            'id_examen' => $this->examen->id_examen,
            'id_usuario' => $this->controlador->id_usuario,
            'id_asignacion_ambiente' => $this->asignacionAmbiente->id_asignacion_ambiente,
        ]);

        $this->actingAs($this->docente)->patchJson(
            "/api/examenes/{$this->examen->id_examen}/controladores/{$idAsignacion}",
            [
                'id_usuario' => $this->controladorAlterno->id_usuario,
                'id_asignacion_ambiente' => $this->asignacionAmbiente->id_asignacion_ambiente,
            ]
        )->assertOk();
        $this->assertDatabaseHas('controlador_examen', [
            'id_controlador_examen' => $idAsignacion,
            'id_usuario' => $this->controladorAlterno->id_usuario,
        ]);

        $this->actingAs($this->docente)->deleteJson(
            "/api/examenes/{$this->examen->id_examen}/controladores/{$idAsignacion}"
        )->assertOk();
        $this->assertDatabaseMissing('controlador_examen', ['id_controlador_examen' => $idAsignacion]);
    }

    public function test_docente_no_gestiona_controladores_de_examenes_ajenos(): void
    {
        $otroExamen = Examen::create([
            'id_asignatura' => $this->examen->id_asignatura,
            'nombre' => 'Otro examen de la asignatura',
            'fecha' => '2026-12-16',
            'hora_inicio' => '09:00:00',
            'duracion_minutos' => 90,
            'estado' => 'PROGRAMADO',
        ]);

        $url = "/api/examenes/{$otroExamen->id_examen}/controladores";
        $this->actingAs($this->docenteAjeno)->getJson($url)->assertForbidden();
        $this->actingAs($this->docenteAjeno)->getJson("{$url}/candidatos")->assertForbidden();
        $this->actingAs($this->docenteAjeno)->postJson($url, [
            'id_usuario' => $this->controlador->id_usuario,
        ])->assertForbidden();
        $this->assertDatabaseMissing('controlador_examen', [
            'id_examen' => $otroExamen->id_examen,
            'id_usuario' => $this->controlador->id_usuario,
        ]);
    }

    public function test_rechaza_usuarios_que_no_sean_controladores_activos_y_evitar_duplicados(): void
    {
        $url = "/api/examenes/{$this->examen->id_examen}/controladores";
        $this->actingAs($this->docente)->postJson($url, [
            'id_usuario' => $this->controlador->id_usuario,
        ])->assertUnprocessable()->assertJsonValidationErrors('id_asignacion_ambiente');

        $this->actingAs($this->docente)->postJson($url, [
            'id_usuario' => $this->estudiante->id_usuario,
            'id_asignacion_ambiente' => $this->asignacionAmbiente->id_asignacion_ambiente,
        ])->assertUnprocessable();

        $this->actingAs($this->docente)->postJson($url, [
            'id_usuario' => $this->controlador->id_usuario,
            'id_asignacion_ambiente' => $this->asignacionAmbiente->id_asignacion_ambiente,
        ])->assertCreated();
        $this->actingAs($this->docente)->postJson($url, [
            'id_usuario' => $this->controlador->id_usuario,
            'id_asignacion_ambiente' => $this->asignacionAmbiente->id_asignacion_ambiente,
        ])->assertStatus(409);
    }

    public function test_asigna_controladores_a_aulas_especificas_y_admite_distribucion_multiple(): void
    {
        $url = "/api/examenes/{$this->examen->id_examen}/controladores";

        $this->actingAs($this->docente)->postJson($url, [
            'id_usuario' => $this->controlador->id_usuario,
            'id_asignacion_ambiente' => $this->asignacionAmbiente->id_asignacion_ambiente,
        ])->assertCreated();
        $this->actingAs($this->docente)->postJson($url, [
            'id_usuario' => $this->controlador->id_usuario,
            'id_asignacion_ambiente' => $this->asignacionAmbienteAlterna->id_asignacion_ambiente,
        ])->assertStatus(409);
        $this->actingAs($this->docente)->postJson($url, [
            'id_usuario' => $this->controladorAlterno->id_usuario,
            'id_asignacion_ambiente' => $this->asignacionAmbiente->id_asignacion_ambiente,
        ])->assertCreated();
        $this->actingAs($this->docente)->postJson($url, [
            'id_usuario' => $this->controlador->id_usuario,
            'id_asignacion_ambiente' => $this->asignacionAmbiente->id_asignacion_ambiente,
        ])->assertStatus(409);

        $this->actingAs($this->docente)
            ->getJson($url)
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonCount(2, 'ambientes');
    }

    public function test_rechaza_traslape_parcial_global_y_muestra_solo_el_intervalo(): void
    {
        $asignaturaAjena = Asignatura::create([
            'codigo' => 'T21-OTRA',
            'nombre' => 'Materia de otro docente',
        ]);
        $asignacionDocente = DB::table('docente_asignatura')
            ->where('id_usuario', $this->docente->id_usuario)
            ->first();
        DB::table('carrera_asignatura')->insert([
            'id_carrera' => $asignacionDocente->id_carrera,
            'id_asignatura' => $asignaturaAjena->id_asignatura,
        ]);
        DB::table('docente_asignatura')->insert([
            'id_usuario' => $this->docenteAjeno->id_usuario,
            'id_carrera' => $asignacionDocente->id_carrera,
            'id_asignatura' => $asignaturaAjena->id_asignatura,
        ]);
        $otroExamen = $this->crearExamen(
            'Examen de otra materia',
            '08:30:00',
            90,
            $asignaturaAjena->id_asignatura
        );
        $ambiente = Ambiente::create([
            'codigo' => 'T21-A3',
            'nombre' => 'Aula de otra materia',
            'capacidad' => 20,
            'estado' => 'DISPONIBLE',
        ]);
        $asignacionAmbiente = AsignacionAmbiente::create([
            'id_examen' => $otroExamen->id_examen,
            'id_ambiente' => $ambiente->id_ambiente,
        ]);

        $this->actingAs($this->admin)->postJson(
            "/api/examenes/{$otroExamen->id_examen}/controladores",
            [
                'id_usuario' => $this->controlador->id_usuario,
                'id_asignacion_ambiente' => $asignacionAmbiente->id_asignacion_ambiente,
            ]
        )->assertCreated();

        $candidatos = $this->actingAs($this->docente)->getJson(
            "/api/examenes/{$this->examen->id_examen}/controladores/candidatos"
        )->assertOk()->json('data');
        $candidato = collect($candidatos)->firstWhere('id_usuario', $this->controlador->id_usuario);
        $this->assertFalse($candidato['disponible']);
        $this->assertSame('08:30', $candidato['conflicto_horario']['hora_inicio']);
        $this->assertSame('10:00', $candidato['conflicto_horario']['hora_fin']);
        $this->assertArrayNotHasKey('id_examen', $candidato['conflicto_horario']);

        $this->actingAs($this->docente)->postJson(
            "/api/examenes/{$this->examen->id_examen}/controladores",
            [
                'id_usuario' => $this->controlador->id_usuario,
                'id_asignacion_ambiente' => $this->asignacionAmbiente->id_asignacion_ambiente,
            ]
        )->assertStatus(409)
            ->assertJsonPath('conflicto_horario.hora_inicio', '08:30')
            ->assertJsonMissingPath('conflicto_horario.id_examen');

        $this->assertDatabaseMissing('controlador_examen', [
            'id_examen' => $this->examen->id_examen,
            'id_usuario' => $this->controlador->id_usuario,
        ]);
    }

    public function test_permite_asignaciones_consecutivas_y_bloquea_otra_aula_simultanea(): void
    {
        $otroExamen = $this->crearExamen('Examen consecutivo', '10:30:00', 90);
        $ambiente = Ambiente::create([
            'codigo' => 'T21-A4',
            'nombre' => 'Aula consecutiva',
            'capacidad' => 20,
            'estado' => 'DISPONIBLE',
        ]);
        $asignacionAmbiente = AsignacionAmbiente::create([
            'id_examen' => $otroExamen->id_examen,
            'id_ambiente' => $ambiente->id_ambiente,
        ]);

        $this->actingAs($this->admin)->postJson(
            "/api/examenes/{$otroExamen->id_examen}/controladores",
            [
                'id_usuario' => $this->controlador->id_usuario,
                'id_asignacion_ambiente' => $asignacionAmbiente->id_asignacion_ambiente,
            ]
        )->assertCreated();

        $url = "/api/examenes/{$this->examen->id_examen}/controladores";
        $this->actingAs($this->docente)->postJson($url, [
            'id_usuario' => $this->controlador->id_usuario,
            'id_asignacion_ambiente' => $this->asignacionAmbiente->id_asignacion_ambiente,
        ])->assertCreated();

        $this->actingAs($this->docente)->postJson($url, [
            'id_usuario' => $this->controlador->id_usuario,
            'id_asignacion_ambiente' => $this->asignacionAmbienteAlterna->id_asignacion_ambiente,
        ])->assertStatus(409);

        $this->actingAs($this->docente)->postJson($url, [
            'id_usuario' => $this->controladorAlterno->id_usuario,
            'id_asignacion_ambiente' => $this->asignacionAmbienteAlterna->id_asignacion_ambiente,
        ])->assertCreated();
    }

    public function test_rechaza_traslape_total_de_horarios(): void
    {
        $otroExamen = $this->crearExamen('Examen con horario idéntico', '09:00:00', 90);
        $ambiente = Ambiente::create([
            'codigo' => 'T21-A6',
            'nombre' => 'Aula horario idéntico',
            'capacidad' => 20,
            'estado' => 'DISPONIBLE',
        ]);
        $asignacionAmbiente = AsignacionAmbiente::create([
            'id_examen' => $otroExamen->id_examen,
            'id_ambiente' => $ambiente->id_ambiente,
        ]);
        $this->actingAs($this->admin)->postJson(
            "/api/examenes/{$otroExamen->id_examen}/controladores",
            [
                'id_usuario' => $this->controlador->id_usuario,
                'id_asignacion_ambiente' => $asignacionAmbiente->id_asignacion_ambiente,
            ]
        )->assertCreated();

        $this->actingAs($this->docente)->postJson(
            "/api/examenes/{$this->examen->id_examen}/controladores",
            [
                'id_usuario' => $this->controlador->id_usuario,
                'id_asignacion_ambiente' => $this->asignacionAmbiente->id_asignacion_ambiente,
            ]
        )->assertStatus(409)
            ->assertJsonPath('conflicto_horario.hora_inicio', '09:00')
            ->assertJsonPath('conflicto_horario.hora_fin', '10:30');
    }

    public function test_cambio_de_horario_revalida_los_controladores_asignados(): void
    {
        $url = "/api/examenes/{$this->examen->id_examen}/controladores";
        $this->actingAs($this->docente)->postJson($url, [
            'id_usuario' => $this->controlador->id_usuario,
            'id_asignacion_ambiente' => $this->asignacionAmbiente->id_asignacion_ambiente,
        ])->assertCreated();

        $otroExamen = $this->crearExamen('Examen que genera conflicto', '11:00:00', 90);
        $ambiente = Ambiente::create([
            'codigo' => 'T21-A5',
            'nombre' => 'Aula cambio horario',
            'capacidad' => 20,
            'estado' => 'DISPONIBLE',
        ]);
        $asignacionAmbiente = AsignacionAmbiente::create([
            'id_examen' => $otroExamen->id_examen,
            'id_ambiente' => $ambiente->id_ambiente,
        ]);
        $this->actingAs($this->admin)->postJson(
            "/api/examenes/{$otroExamen->id_examen}/controladores",
            [
                'id_usuario' => $this->controlador->id_usuario,
                'id_asignacion_ambiente' => $asignacionAmbiente->id_asignacion_ambiente,
            ]
        )->assertCreated();

        $this->actingAs($this->docente)->patchJson(
            "/api/examenes/{$this->examen->id_examen}",
            ['hora_inicio' => '11:30']
        )->assertStatus(409)
            ->assertJsonPath('conflicto_horario.hora_inicio', '11:00');

        $this->assertSame('09:00:00', $this->examen->fresh()->hora_inicio);
    }

    public function test_rechaza_un_aula_que_no_pertenece_al_examen(): void
    {
        $otroExamen = Examen::create([
            'id_asignatura' => $this->examen->id_asignatura,
            'nombre' => 'Examen de otra aula',
            'fecha' => '2026-12-17',
            'hora_inicio' => '09:00:00',
            'duracion_minutos' => 90,
            'estado' => 'PROGRAMADO',
        ]);
        $ambienteAjeno = Ambiente::create([
            'codigo' => 'T05-A3',
            'nombre' => 'Aula ajena',
            'capacidad' => 20,
            'estado' => 'DISPONIBLE',
        ]);
        $asignacionAjena = AsignacionAmbiente::create([
            'id_examen' => $otroExamen->id_examen,
            'id_ambiente' => $ambienteAjeno->id_ambiente,
        ]);
        $url = "/api/examenes/{$this->examen->id_examen}/controladores";

        $this->actingAs($this->docente)->postJson($url, [
            'id_usuario' => $this->controlador->id_usuario,
            'id_asignacion_ambiente' => $asignacionAjena->id_asignacion_ambiente,
        ])->assertUnprocessable();

        $asignacion = $this->actingAs($this->docente)->postJson($url, [
            'id_usuario' => $this->controlador->id_usuario,
            'id_asignacion_ambiente' => $this->asignacionAmbiente->id_asignacion_ambiente,
        ])->assertCreated()->json('asignacion');

        $this->actingAs($this->docente)->patchJson(
            "{$url}/{$asignacion['id_controlador_examen']}",
            [
                'id_usuario' => $this->controlador->id_usuario,
                'id_asignacion_ambiente' => $asignacionAjena->id_asignacion_ambiente,
            ]
        )->assertUnprocessable();
    }

    public function test_docente_consulta_registros_de_ingreso_de_sus_examenes(): void
    {
        $carreraId = DB::table('docente_asignatura')
            ->where('id_usuario', $this->docente->id_usuario)
            ->value('id_carrera');
        $estudiante = Estudiante::create([
            'ci' => '7788123',
            'nombre' => 'Estudiante',
            'apellido' => 'Ingresado',
            'codigo_universitario' => '20261234',
            'id_carrera' => $carreraId,
            'correo' => 'ingresado@example.com',
            'estado' => 'ACTIVO',
        ]);
        $ambiente = Ambiente::create([
            'codigo' => 'A-101',
            'nombre' => 'Aula 101',
            'capacidad' => 30,
            'estado' => 'DISPONIBLE',
        ]);
        $asignacionAmbiente = AsignacionAmbiente::create([
            'id_examen' => $this->examen->id_examen,
            'id_ambiente' => $ambiente->id_ambiente,
        ]);
        $habilitacion = Habilitacion::create([
            'id_examen' => $this->examen->id_examen,
            'id_estudiante' => $estudiante->id_estudiante,
            'id_asignacion_ambiente' => $asignacionAmbiente->id_asignacion_ambiente,
            'estado' => 'HABILITADO',
        ]);
        $ingreso = Ingreso::create([
            'id_examen' => $this->examen->id_examen,
            'id_habilitacion' => $habilitacion->id_habilitacion,
            'id_asignacion_ambiente' => $asignacionAmbiente->id_asignacion_ambiente,
            'id_usuario' => $this->docente->id_usuario,
        ]);

        $this->actingAs($this->docente)
            ->getJson("/api/ingresos?id_examen={$this->examen->id_examen}")
            ->assertOk()
            ->assertJsonPath('data.0.id_ingreso', $ingreso->id_ingreso)
            ->assertJsonPath('data.0.habilitacion.estudiante.id_estudiante', $estudiante->id_estudiante);
    }

    private function crearUsuario(string $prefijo, Rol $rol): Usuario
    {
        $identificador = strtolower(bin2hex(random_bytes(3)));

        return Usuario::create([
            'nombre' => ucfirst($prefijo),
            'apellido' => 'Prueba',
            'correo' => "{$prefijo}.{$identificador}@example.com",
            'username' => "{$prefijo}_{$identificador}",
            'password_hash' => PasswordHasher::hash('Clave123!'),
            'id_rol' => $rol->id_rol,
            'estado' => 'ACTIVO',
        ]);
    }

    private function crearExamen(
        string $nombre,
        string $horaInicio,
        int $duracion,
        ?int $idAsignatura = null
    ): Examen
    {
        $examen = Examen::create([
            'id_asignatura' => $idAsignatura ?? $this->examen->id_asignatura,
            'nombre' => $nombre,
            'fecha' => $this->examen->fecha->format('Y-m-d'),
            'hora_inicio' => $horaInicio,
            'duracion_minutos' => $duracion,
            'estado' => 'PROGRAMADO',
        ]);
        $docente = $idAsignatura === null ? $this->docente : $this->docenteAjeno;
        $examen->forceFill(['id_docente' => $docente->id_usuario])->save();

        return $examen;
    }
}
