<?php

declare(strict_types=1);

namespace Tests\Feature\Sprint4;

use App\Models\Ambiente;
use App\Models\AsignacionAmbiente;
use App\Models\Asignatura;
use App\Models\AuditLog;
use App\Models\Carrera;
use App\Models\Estudiante;
use App\Models\Examen;
use App\Models\Expulsion;
use App\Models\Facultad;
use App\Models\Habilitacion;
use App\Models\Incidencia;
use App\Models\Ingreso;
use App\Models\Permiso;
use App\Models\Rol;
use App\Models\Usuario;
use App\Services\HabilitacionService;
use App\Services\QrTokenService;
use App\Utilities\PasswordHasher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Inc01ExpulsionEstudianteTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $operador;
    private string $token;
    private Examen $examen;
    private Estudiante $estudiante;
    private Habilitacion $habilitacion;
    private Ingreso $ingreso;

    protected function setUp(): void
    {
        parent::setUp();
        $rol = Rol::create(['nombre' => 'CONTROL_INGRESO', 'descripcion' => 'Control de ingreso']);
        $this->operador = Usuario::create([
            'nombre' => 'Control', 'apellido' => 'Prueba', 'correo' => 'control.expulsion@test.bo',
            'username' => 'control_expulsion', 'password_hash' => PasswordHasher::hash('Clave123!'),
            'id_rol' => $rol->id_rol, 'estado' => 'ACTIVO',
        ]);
        $this->token = $this->operador->createToken('test-expulsion')->plainTextToken;
        $facultad = Facultad::create(['codigo' => 'FCT', 'nombre' => 'Facultad de Tecnología']);
        $carrera = Carrera::create(['codigo' => 'SIS', 'nombre' => 'Sistemas', 'id_facultad' => $facultad->id_facultad]);
        $asignatura = Asignatura::create(['codigo' => 'SIS-101', 'nombre' => 'Programación']);
        $this->examen = Examen::create(['id_asignatura' => $asignatura->id_asignatura, 'nombre' => 'Parcial', 'fecha' => '2026-11-20', 'hora_inicio' => '09:00:00', 'duracion_minutos' => 90, 'estado' => 'PROGRAMADO']);
        $ambiente = Ambiente::create(['codigo' => 'A-1', 'nombre' => 'Aula 1', 'capacidad' => 30, 'estado' => 'DISPONIBLE']);
        $asignacion = AsignacionAmbiente::create(['id_examen' => $this->examen->id_examen, 'id_ambiente' => $ambiente->id_ambiente]);
        $this->estudiante = Estudiante::create(['ci' => '1234567', 'nombre' => 'Ana', 'apellido' => 'Pérez', 'codigo_universitario' => '20240001', 'id_carrera' => $carrera->id_carrera, 'correo' => 'ana@test.bo', 'estado' => 'ACTIVO']);
        $this->habilitacion = Habilitacion::create(['id_estudiante' => $this->estudiante->id_estudiante, 'id_examen' => $this->examen->id_examen, 'id_asignacion_ambiente' => $asignacion->id_asignacion_ambiente, 'estado' => 'HABILITADO']);
        $this->ingreso = Ingreso::create(['id_examen' => $this->examen->id_examen, 'id_habilitacion' => $this->habilitacion->id_habilitacion, 'id_asignacion_ambiente' => $asignacion->id_asignacion_ambiente, 'id_usuario' => $this->operador->id_usuario]);

        $this->asignarControladorDePrueba($this->operador, $this->examen);
    }

    private function conToken(): static
    {
        return $this->withHeader('Authorization', "Bearer {$this->token}");
    }

    public function test_registro_crea_expulsion_incidencia_cambia_estado_y_audita(): void
    {
        $this->conToken()->postJson("/api/examenes/{$this->examen->id_examen}/expulsiones", [
            'id_estudiante' => $this->estudiante->id_estudiante, 'motivo' => 'INTENTO_COPIA',
        ])->assertCreated()->assertJsonPath('motivo', 'INTENTO_COPIA');

        $this->assertDatabaseHas('expulsion', ['id_ingreso' => $this->ingreso->id_ingreso, 'motivo' => 'INTENTO_COPIA']);
        $this->assertDatabaseHas('incidencia', ['id_estudiante' => $this->estudiante->id_estudiante, 'tipo' => 'INTENTO_COPIA']);
        $this->assertDatabaseHas('habilitacion', ['id_habilitacion' => $this->habilitacion->id_habilitacion, 'estado' => 'EXPULSADO']);
        $this->assertDatabaseHas('audit_logs', ['accion' => 'REGISTRO_EXPULSION_ESTUDIANTE']);
        self::assertSame('EXPULSADO', HabilitacionService::verificarHabilitacion($this->estudiante, $this->examen)['estado']);

        $this->conToken()->postJson('/api/verificaciones/documento', [
            'tipo' => 'CI',
            'valor' => $this->estudiante->ci,
            'examen_id' => $this->examen->id_examen,
        ])->assertConflict()
            ->assertJsonPath('estado_habilitacion', 'EXPULSADO')
            ->assertJsonPath('message', 'El estudiante fue expulsado de este examen y no puede volver a ingresar.')
            ->assertJsonPath('ingreso_previo.expulsion.motivo', 'INTENTO_COPIA');
    }

    public function test_rechaza_falta_de_ingreso_motivo_invalido_y_otro_sin_detalle(): void
    {
        $sinIngreso = Estudiante::create(['ci' => '7654321', 'nombre' => 'Luis', 'apellido' => 'Prueba', 'codigo_universitario' => '20240002', 'id_carrera' => $this->estudiante->id_carrera, 'correo' => 'luis@test.bo', 'estado' => 'ACTIVO']);
        Habilitacion::create(['id_estudiante' => $sinIngreso->id_estudiante, 'id_examen' => $this->examen->id_examen, 'id_asignacion_ambiente' => $this->habilitacion->id_asignacion_ambiente, 'estado' => 'HABILITADO']);
        $this->conToken()->postJson("/api/examenes/{$this->examen->id_examen}/expulsiones", ['id_estudiante' => $sinIngreso->id_estudiante, 'motivo' => 'INTENTO_COPIA'])->assertUnprocessable()->assertJsonPath('code', 'ESTUDIANTE_SIN_INGRESO');
        $this->conToken()->postJson("/api/examenes/{$this->examen->id_examen}/expulsiones", ['id_ingreso' => $this->ingreso->id_ingreso, 'motivo' => 'MOTIVO_INVALIDO'])->assertUnprocessable();
        $this->conToken()->postJson("/api/examenes/{$this->examen->id_examen}/expulsiones", ['id_ingreso' => $this->ingreso->id_ingreso, 'motivo' => 'OTRO'])->assertUnprocessable();
    }

    public function test_una_segunda_expulsion_retoma_conflicto_y_no_duplica(): void
    {
        $payload = ['id_ingreso' => $this->ingreso->id_ingreso, 'motivo' => 'INTENTO_COPIA'];
        $this->conToken()->postJson("/api/examenes/{$this->examen->id_examen}/expulsiones", $payload)->assertCreated();
        $this->conToken()->postJson("/api/examenes/{$this->examen->id_examen}/expulsiones", $payload)->assertStatus(409)->assertJsonPath('code', 'ESTUDIANTE_YA_EXPULSADO');
        $this->assertSame(1, Expulsion::count());
    }

    public function test_expone_el_estado_y_detalle_en_el_listado_de_ingresos(): void
    {
        $this->conToken()->postJson("/api/examenes/{$this->examen->id_examen}/expulsiones", ['id_ingreso' => $this->ingreso->id_ingreso, 'motivo' => 'OTRO', 'descripcion' => 'Observación detallada'])->assertCreated();
        $this->conToken()->getJson("/api/ingresos?id_examen={$this->examen->id_examen}")->assertOk()->assertJsonPath('data.0.estado', 'EXPULSADO')->assertJsonPath('data.0.expulsion.descripcion', 'Observación detallada');
    }

    public function test_el_antecedente_aparece_en_otro_examen_y_sobrevive_a_la_baja_de_la_incidencia(): void
    {
        $permiso = Permiso::firstOrCreate(['nombre' => 'REGISTRAR_INCIDENCIAS']);
        $this->operador->rol->permisos()->syncWithoutDetaching([$permiso->id_permiso]);
        $detalle = 'Ingresó apuntes prohibidos al examen.';
        $this->conToken()->postJson("/api/examenes/{$this->examen->id_examen}/expulsiones", [
            'id_ingreso' => $this->ingreso->id_ingreso,
            'motivo' => 'OTRO',
            'descripcion' => $detalle,
        ])->assertCreated();

        $incidencia = Incidencia::where('tipo', 'OTRO')->sole();
        $this->conToken()->deleteJson("/api/incidencias/{$incidencia->id_incidencia}")->assertOk();
        AuditLog::create([
            'accion' => 'REGISTRO_EXPULSION_ESTUDIANTE',
            'entidad' => 'expulsion',
            'id_registro' => '1000',
            'fecha_hora' => now()->subDay(),
            'informacion' => ['id_estudiante' => (string) $this->estudiante->id_estudiante, 'motivo' => 'INTENTO_COPIA'],
        ]);

        $siguiente = $this->examen->replicate();
        $siguiente->fecha = '2026-11-27';
        $siguiente->save();
        $sala = $this->asignarControladorDePrueba($this->operador, $siguiente);
        Habilitacion::create([
            'id_examen' => $siguiente->id_examen,
            'id_estudiante' => $this->estudiante->id_estudiante,
            'id_asignacion_ambiente' => $sala->id_asignacion_ambiente,
            'estado' => 'HABILITADO',
        ]);

        $documento = [
            'examen_id' => $siguiente->id_examen,
            'tipo' => 'CI',
            'valor' => $this->estudiante->ci,
        ];
        $this->conToken()->postJson('/api/verificaciones/documento', $documento)
            ->assertConflict()->assertJsonPath('code', 'FOTO_OBLIGATORIA')
            ->assertJsonMissingPath('antecedentes_disciplinarios');

        $this->crearFotoAprobadaParaEstudiante($this->estudiante);
        $qr = app(QrTokenService::class)->generarToken($this->estudiante->id_estudiante);
        $this->conToken()->postJson('/api/verificaciones/qr', ['examen_id' => $siguiente->id_examen, 'token' => $qr])
            ->assertOk()->assertJsonPath('habilitacion.habilitado', true)
            ->assertJsonCount(2, 'antecedentes_disciplinarios')
            ->assertJsonPath('antecedentes_disciplinarios.0.detalle', $detalle)
            ->assertJsonPath('antecedentes_disciplinarios.1.etiqueta', 'Intento de copia o fraude académico');

        $rolDocente = Rol::firstOrCreate(['nombre' => 'DOCENTE']);
        $docente = Usuario::create([
            'nombre' => 'Docente', 'apellido' => 'Prueba', 'correo' => 'docente.expulsion@test.bo',
            'username' => 'docente_expulsion', 'password_hash' => PasswordHasher::hash('Clave123!'),
            'id_rol' => $rolDocente->id_rol, 'estado' => 'ACTIVO',
        ]);
        DB::table('carrera_asignatura')->insert([
            'id_carrera' => $this->estudiante->id_carrera,
            'id_asignatura' => $siguiente->id_asignatura,
        ]);
        $siguiente->forceFill(['id_docente' => $docente->id_usuario])->save();
        DB::table('docente_asignatura')->insert([
            'id_usuario' => $docente->id_usuario,
            'id_carrera' => $this->estudiante->id_carrera,
            'id_asignatura' => $siguiente->id_asignatura,
        ]);
        $this->app['auth']->forgetGuards();
        $this->withToken($docente->createToken('docente')->plainTextToken)
            ->postJson('/api/verificaciones/documento', $documento)
            ->assertOk()->assertJsonPath('antecedentes_disciplinarios.0.detalle', $detalle);

        $rolAdmin = Rol::firstOrCreate(['nombre' => 'ADMINISTRADOR']);
        $permisoEstudiantes = Permiso::firstOrCreate(['nombre' => 'GESTIONAR_ESTUDIANTES']);
        $rolAdmin->permisos()->syncWithoutDetaching([$permisoEstudiantes->id_permiso]);
        $admin = $docente->replicate()->fill([
            'correo' => 'admin.expulsion@test.bo',
            'username' => 'admin_expulsion',
            'id_rol' => $rolAdmin->id_rol,
        ]);
        $admin->save();
        $this->app['auth']->forgetGuards();
        $this->withToken($admin->createToken('administrador')->plainTextToken)
            ->deleteJson("/api/estudiantes/{$this->estudiante->id_estudiante}")
            ->assertConflict();
    }

    public function test_requiere_autenticacion_y_rol_autorizado(): void
    {
        $url = "/api/examenes/{$this->examen->id_examen}/expulsiones";
        $this->postJson($url, ['id_ingreso' => $this->ingreso->id_ingreso, 'motivo' => 'INTENTO_COPIA'])->assertUnauthorized();
        $rol = Rol::where('nombre', 'ESTUDIANTE')->firstOrFail();
        $usuario = Usuario::create(['nombre' => 'Estudiante', 'apellido' => 'Test', 'correo' => 'est@test.bo', 'username' => 'est_expulsion', 'password_hash' => PasswordHasher::hash('Clave123!'), 'id_rol' => $rol->id_rol, 'estado' => 'ACTIVO']);
        $this->withHeader('Authorization', 'Bearer '.$usuario->createToken('student')->plainTextToken)->postJson($url, ['id_ingreso' => $this->ingreso->id_ingreso, 'motivo' => 'INTENTO_COPIA'])->assertForbidden();
    }
}
