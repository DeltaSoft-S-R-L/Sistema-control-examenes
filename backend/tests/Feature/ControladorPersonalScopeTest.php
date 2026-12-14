<?php

namespace Tests\Feature;

use App\Mail\ConfirmacionRegistroMail;
use App\Models\Ambiente;
use App\Models\AsignacionAmbiente;
use App\Models\Asignatura;
use App\Models\Carrera;
use App\Models\Examen;
use App\Models\Facultad;
use App\Models\Rol;
use App\Models\Usuario;
use App\Utilities\PasswordHasher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\Support\SQLiteSeguroTestCase;

class ControladorPersonalScopeTest extends SQLiteSeguroTestCase
{
    public function test_docente_crea_solo_cuentas_de_control_y_consulta_su_personal(): void
    {
        Mail::fake();
        $contexto = $this->crearContexto();
        Sanctum::actingAs($contexto['docente']);

        $creado = $this->postJson('/api/docente/controladores', [
            'nombre' => 'Carlos',
            'apellido' => 'Rojas',
            'correo' => 'carlos.rojas@umss.edu.bo',
            'username' => 'carlos_rojas_control',
            'id_rol' => $contexto['rolAdmin']->id_rol,
            'password' => 'Clave1234',
        ])->assertCreated()
            ->assertJsonPath('message', 'Personal de control creado correctamente.');
        Mail::assertSent(ConfirmacionRegistroMail::class, fn ($mail) => $mail->hasTo('carlos.rojas@umss.edu.bo'));

        $idControlador = $creado->json('usuario.id_usuario');
        $this->postJson("/api/cuentas/{$idControlador}/reenviar-confirmacion")->assertOk();
        $this->postJson("/api/cuentas/{$contexto['docente']->id_usuario}/reenviar-confirmacion")->assertNotFound();
        Mail::assertSentCount(2);
        $this->assertDatabaseHas('usuario', [
            'id_usuario' => $idControlador,
            'id_rol' => $contexto['rolControl']->id_rol,
        ]);
        $this->assertDatabaseHas('docente_controlador', [
            'id_docente' => $contexto['docente']->id_usuario,
            'id_controlador' => $idControlador,
        ]);
        $controladorCreado = Usuario::findOrFail($idControlador);
        $this->assertTrue(PasswordHasher::verify('Clave1234', $controladorCreado->password_hash));

        $this->getJson('/api/controladores')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonFragment(['id_usuario' => $idControlador]);

        Sanctum::actingAs($contexto['admin']);
        $this->getJson('/api/controladores')
            ->assertOk()
            ->assertJsonCount(3, 'data');
    }

    public function test_docente_no_puede_editar_ni_asignar_controladores_ajenos(): void
    {
        $contexto = $this->crearContexto();
        Sanctum::actingAs($contexto['docente']);

        $this->patchJson('/api/docente/controladores/'.$contexto['controladorAjeno']->id_usuario, [
            'nombre' => $contexto['controladorAjeno']->nombre,
            'apellido' => $contexto['controladorAjeno']->apellido,
            'correo' => $contexto['controladorAjeno']->correo,
            'username' => $contexto['controladorAjeno']->username,
            'estado' => 'REVOCADO',
        ])->assertNotFound();

        $this->postJson('/api/examenes/'.$contexto['examen']->id_examen.'/controladores', [
            'id_usuario' => $contexto['controladorAjeno']->id_usuario,
            'id_asignacion_ambiente' => $contexto['asignacion']->id_asignacion_ambiente,
        ])->assertUnprocessable();

        $this->getJson('/api/examenes/'.$contexto['examenAjeno']->id_examen.'/controladores')
            ->assertForbidden();
    }

    public function test_administrador_tiene_acceso_global_a_examenes_y_asignaciones(): void
    {
        $contexto = $this->crearContexto();
        Sanctum::actingAs($contexto['admin']);

        $this->getJson('/api/controladores/examenes?per_page=100')
            ->assertOk()
            ->assertJsonFragment(['id_examen' => $contexto['examen']->id_examen]);

        $this->postJson('/api/examenes/'.$contexto['examen']->id_examen.'/controladores', [
            'id_usuario' => $contexto['controladorAjeno']->id_usuario,
            'id_asignacion_ambiente' => $contexto['asignacion']->id_asignacion_ambiente,
        ])->assertCreated();

        $this->getJson('/api/examenes/'.$contexto['examen']->id_examen.'/controladores')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    private function crearContexto(): array
    {
        $rolAdmin = Rol::create(['nombre' => 'ADMINISTRADOR', 'descripcion' => 'Administrador']);
        $rolDocente = Rol::create(['nombre' => 'DOCENTE', 'descripcion' => 'Docente']);
        $rolControl = Rol::create(['nombre' => 'CONTROL_INGRESO', 'descripcion' => 'Control']);

        $admin = $this->crearUsuario('admin', $rolAdmin);
        $docente = $this->crearUsuario('docente1', $rolDocente);
        $docenteAjeno = $this->crearUsuario('docente2', $rolDocente);
        $controlador = $this->crearUsuario('control1', $rolControl);
        $controladorAjeno = $this->crearUsuario('control2', $rolControl);

        $facultad = Facultad::create(['codigo' => 'OWN', 'nombre' => 'Facultad ownership']);
        $carrera = Carrera::create(['id_facultad' => $facultad->id_facultad, 'codigo' => 'OWN-1', 'nombre' => 'Carrera ownership']);
        $asignatura = Asignatura::create(['codigo' => 'OWN-101', 'nombre' => 'Materia docente']);
        $asignaturaAjena = Asignatura::create(['codigo' => 'OWN-102', 'nombre' => 'Materia ajena']);
        $asignatura->carreras()->attach($carrera->id_carrera);
        $asignaturaAjena->carreras()->attach($carrera->id_carrera);
        DB::table('docente_asignatura')->insert([
            ['id_usuario' => $docente->id_usuario, 'id_carrera' => $carrera->id_carrera, 'id_asignatura' => $asignatura->id_asignatura],
            ['id_usuario' => $docenteAjeno->id_usuario, 'id_carrera' => $carrera->id_carrera, 'id_asignatura' => $asignaturaAjena->id_asignatura],
        ]);
        DB::table('docente_controlador')->insert([
            ['id_docente' => $docente->id_usuario, 'id_controlador' => $controlador->id_usuario],
            ['id_docente' => $docenteAjeno->id_usuario, 'id_controlador' => $controladorAjeno->id_usuario],
        ]);

        $examen = Examen::create([
            'id_asignatura' => $asignatura->id_asignatura,
            'nombre' => 'Examen propio',
            'fecha' => '2026-12-18',
            'hora_inicio' => '09:00:00',
            'duracion_minutos' => 90,
            'estado' => 'PROGRAMADO',
        ]);
        $examen->forceFill(['id_docente' => $docente->id_usuario])->save();
        $examenAjeno = Examen::create([
            'id_asignatura' => $asignaturaAjena->id_asignatura,
            'nombre' => 'Examen ajeno',
            'fecha' => '2026-12-18',
            'hora_inicio' => '12:00:00',
            'duracion_minutos' => 90,
            'estado' => 'PROGRAMADO',
        ]);
        $examenAjeno->forceFill(['id_docente' => $docenteAjeno->id_usuario])->save();
        $ambiente = Ambiente::create(['codigo' => 'OWN-A1', 'nombre' => 'Aula ownership', 'capacidad' => 25, 'estado' => 'DISPONIBLE']);
        $asignacion = AsignacionAmbiente::create(['id_examen' => $examen->id_examen, 'id_ambiente' => $ambiente->id_ambiente]);

        return compact('admin', 'docente', 'docenteAjeno', 'controlador', 'controladorAjeno', 'rolAdmin', 'rolControl', 'examen', 'examenAjeno', 'asignacion');
    }

    private function crearUsuario(string $prefijo, Rol $rol): Usuario
    {
        return Usuario::create([
            'nombre' => ucfirst($prefijo),
            'apellido' => 'Prueba',
            'correo' => $prefijo.'@umss.edu.bo',
            'username' => $prefijo.'_user',
            'password_hash' => PasswordHasher::hash('Clave123!'),
            'id_rol' => $rol->id_rol,
            'estado' => 'ACTIVO',
        ]);
    }
}
