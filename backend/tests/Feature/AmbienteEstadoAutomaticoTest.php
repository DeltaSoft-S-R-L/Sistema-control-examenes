<?php

namespace Tests\Feature;

use App\Models\Ambiente;
use App\Models\AsignacionAmbiente;
use App\Models\Asignatura;
use App\Models\Carrera;
use App\Models\Examen;
use App\Models\Facultad;
use App\Models\Rol;
use App\Models\Usuario;
use App\Services\EstadoAmbienteService;
use App\Utilities\PasswordHasher;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\SQLiteSeguroTestCase;

class AmbienteEstadoAutomaticoTest extends SQLiteSeguroTestCase
{
    private Usuario $docente;
    private Usuario $admin;
    private Asignatura $asignatura;

    protected function setUp(): void
    {
        parent::setUp();

        $rolDocente = Rol::create(['nombre' => 'DOCENTE', 'descripcion' => 'Docente']);
        $rolAdmin = Rol::create(['nombre' => 'ADMINISTRADOR', 'descripcion' => 'Administrador']);
        $this->docente = $this->crearUsuario('docente_estado', $rolDocente);
        $this->admin = $this->crearUsuario('admin_estado', $rolAdmin);

        $facultad = Facultad::create(['codigo' => 'FEST', 'nombre' => 'Facultad de estado']);
        $carrera = Carrera::create([
            'id_facultad' => $facultad->id_facultad,
            'codigo' => 'CEST',
            'nombre' => 'Carrera de estado',
        ]);
        $this->asignatura = Asignatura::create(['codigo' => 'AEST', 'nombre' => 'Asignatura de estado']);
        $this->asignatura->carreras()->attach($carrera->id_carrera);
        DB::table('docente_asignatura')->insert([
            'id_usuario' => $this->docente->id_usuario,
            'id_carrera' => $carrera->id_carrera,
            'id_asignatura' => $this->asignatura->id_asignatura,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_scheduler_marca_ocupado_y_libera_el_ambiente_al_terminar(): void
    {
        Carbon::setTestNow(CarbonImmutable::parse('2026-12-11 10:00:00', 'America/La_Paz'));
        $ambiente = $this->crearAmbiente();
        $examen = $this->crearExamen($ambiente, '09:00:00', 120);

        Artisan::call('ambientes:actualizar-estados');

        $this->assertSame('OCUPADO', $ambiente->fresh()->estado);
        $this->assertSame('DISPONIBLE', $ambiente->fresh()->estado_administrativo);

        Carbon::setTestNow(CarbonImmutable::parse('2026-12-11 11:00:00', 'America/La_Paz'));
        Artisan::call('ambientes:actualizar-estados');

        $this->assertSame('DISPONIBLE', $ambiente->fresh()->estado);
        $this->assertSame('PROGRAMADO', $examen->fresh()->estado);
    }

    public function test_mantenimiento_prevalece_y_cancelacion_libera_automaticamente(): void
    {
        Carbon::setTestNow(CarbonImmutable::parse('2026-12-11 10:00:00', 'America/La_Paz'));
        $ambiente = $this->crearAmbiente('NO_DISPONIBLE');
        $examen = $this->crearExamen($ambiente, '09:00:00', 120);

        Artisan::call('ambientes:actualizar-estados');
        $this->assertSame('NO_DISPONIBLE', $ambiente->fresh()->estado);

        $examen->update(['estado' => 'CANCELADO']);
        $ambiente->update(['estado_administrativo' => 'DISPONIBLE']);
        app(EstadoAmbienteService::class)->actualizarEstados();

        $this->assertSame('DISPONIBLE', $ambiente->fresh()->estado);
        $this->assertSame('DISPONIBLE', $ambiente->fresh()->estado_administrativo);
    }

    public function test_no_permite_un_traslape_pero_acepta_programacion_consecutiva(): void
    {
        Carbon::setTestNow(CarbonImmutable::parse('2026-12-11 10:00:00', 'America/La_Paz'));
        $ambiente = $this->crearAmbiente();
        $this->crearExamen($ambiente, '09:00:00', 120);
        app(EstadoAmbienteService::class)->actualizarEstados();

        $payload = [
            'id_asignatura' => $this->asignatura->id_asignatura,
            'nombre' => 'Examen superpuesto',
            'fecha' => '2026-12-11',
            'hora_inicio' => '10:30',
            'duracion_minutos' => 60,
            'estado' => 'PROGRAMADO',
            'id_ambiente' => $ambiente->id_ambiente,
        ];
        $this->actingAs($this->docente)
            ->postJson('/api/examenes', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('id_ambiente');

        $payload['nombre'] = 'Examen consecutivo';
        $payload['hora_inicio'] = '11:00';
        $this->actingAs($this->docente)
            ->postJson('/api/examenes', $payload)
            ->assertCreated();

        $this->assertSame(2, Examen::count());
    }

    public function test_rechaza_programar_mantenimiento_y_revalida_al_editar_un_examen(): void
    {
        Carbon::setTestNow(CarbonImmutable::parse('2026-12-11 08:00:00', 'America/La_Paz'));
        $ambienteMantenimiento = $this->crearAmbiente('NO_DISPONIBLE');
        $payload = [
            'id_asignatura' => $this->asignatura->id_asignatura,
            'nombre' => 'Examen en mantenimiento',
            'fecha' => '2026-12-11',
            'hora_inicio' => '12:00',
            'duracion_minutos' => 60,
            'estado' => 'PROGRAMADO',
            'id_ambiente' => $ambienteMantenimiento->id_ambiente,
        ];
        $this->actingAs($this->docente)
            ->postJson('/api/examenes', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('id_ambiente');

        $ambienteDisponible = $this->crearAmbiente();
        $examenA = $this->crearExamen($ambienteDisponible, '09:00:00', 120);
        $examenB = $this->crearExamen($ambienteDisponible, '12:00:00', 60);
        $examenB->forceFill(['id_docente' => $this->docente->id_usuario])->save();

        $this->actingAs($this->docente)
            ->patchJson('/api/examenes/'.$examenB->id_examen, ['hora_inicio' => '10:00'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('id_ambiente');

        $this->assertSame('12:00:00', $examenB->fresh()->hora_inicio);
        $this->assertSame(2, Examen::count());
        $this->assertSame('NO_DISPONIBLE', $ambienteMantenimiento->fresh()->estado_administrativo);
    }

    public function test_administrador_puede_aplicar_mantenimiento_y_al_rehabilitar_se_conserva_ocupacion(): void
    {
        Carbon::setTestNow(CarbonImmutable::parse('2026-12-11 10:00:00', 'America/La_Paz'));
        $ambiente = $this->crearAmbiente();
        $this->crearExamen($ambiente, '09:00:00', 120);
        app(EstadoAmbienteService::class)->actualizarEstados();
        $this->assertSame('OCUPADO', $ambiente->fresh()->estado);

        $this->actingAs($this->admin)->patchJson('/api/ambientes/'.$ambiente->id_ambiente, [
            'estado_administrativo' => 'NO_DISPONIBLE',
        ])->assertOk()
            ->assertJsonPath('estado_administrativo', 'NO_DISPONIBLE')
            ->assertJsonPath('estado', 'NO_DISPONIBLE');

        $this->actingAs($this->admin)->patchJson('/api/ambientes/'.$ambiente->id_ambiente, [
            'estado_administrativo' => 'DISPONIBLE',
        ])->assertOk()
            ->assertJsonPath('estado_administrativo', 'DISPONIBLE')
            ->assertJsonPath('estado', 'OCUPADO');
    }

    private function crearAmbiente(string $estadoAdministrativo = 'DISPONIBLE'): Ambiente
    {
        return Ambiente::create([
            'codigo' => 'EST-'.strtolower(bin2hex(random_bytes(3))),
            'nombre' => 'Ambiente de estado',
            'capacidad' => 30,
            'estado' => $estadoAdministrativo,
            'estado_administrativo' => $estadoAdministrativo,
        ]);
    }

    private function crearExamen(Ambiente $ambiente, string $hora, int $duracion): Examen
    {
        $examen = Examen::create([
            'id_asignatura' => $this->asignatura->id_asignatura,
            'nombre' => 'Examen ambiente',
            'fecha' => '2026-12-11',
            'hora_inicio' => $hora,
            'duracion_minutos' => $duracion,
            'estado' => 'PROGRAMADO',
        ]);
        AsignacionAmbiente::create([
            'id_examen' => $examen->id_examen,
            'id_ambiente' => $ambiente->id_ambiente,
        ]);

        return $examen;
    }

    private function crearUsuario(string $username, Rol $rol): Usuario
    {
        return Usuario::create([
            'nombre' => 'Usuario',
            'apellido' => 'Prueba',
            'correo' => $username.'@example.test',
            'username' => $username,
            'password_hash' => PasswordHasher::hash('Clave123!'),
            'id_rol' => $rol->id_rol,
            'estado' => 'ACTIVO',
        ]);
    }
}
