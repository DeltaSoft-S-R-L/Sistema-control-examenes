<?php

namespace Tests\Feature;

use App\Models\Asignatura;
use App\Models\AuditLog;
use App\Models\Carrera;
use App\Models\Estudiante;
use App\Models\Examen;
use App\Models\Facultad;
use App\Models\Habilitacion;
use App\Models\Rol;
use App\Models\Usuario;
use App\Utilities\PasswordHasher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;
use Tests\Support\SQLiteSeguroTestCase;

class DocenteControlIncidenciasTest extends SQLiteSeguroTestCase
{
    public function test_docente_registra_y_consulta_incidencias_solo_de_su_carrera(): void
    {
        $sufijo = strtolower(bin2hex(random_bytes(4)));
        $rol = Rol::create(['nombre' => 'DOCENTE', 'descripcion' => 'Docente']);
        $docente = Usuario::create([
            'nombre' => 'Docente',
            'apellido' => 'Prueba',
            'correo' => "docente_{$sufijo}@example.com",
            'username' => "docente_{$sufijo}",
            'password_hash' => PasswordHasher::hash('Password123'),
            'id_rol' => $rol->id_rol,
            'estado' => 'ACTIVO',
        ]);
        $token = $docente->createToken('docente-incidencias')->plainTextToken;

        $facultad = Facultad::create(['codigo' => "F{$sufijo}", 'nombre' => 'Facultad de prueba']);
        $carreraAsignada = Carrera::create([
            'codigo' => "CA{$sufijo}",
            'nombre' => 'Carrera asignada',
            'id_facultad' => $facultad->id_facultad,
        ]);
        $carreraNoAsignada = Carrera::create([
            'codigo' => "CN{$sufijo}",
            'nombre' => 'Carrera no asignada',
            'id_facultad' => $facultad->id_facultad,
        ]);
        $asignatura = Asignatura::create([
            'codigo' => "A{$sufijo}",
            'nombre' => 'Asignatura de prueba',
            'descripcion' => 'Materia temporal',
        ]);
        DB::table('carrera_asignatura')->insert([
            'id_carrera' => $carreraAsignada->id_carrera,
            'id_asignatura' => $asignatura->id_asignatura,
        ]);
        DB::table('docente_asignatura')->insert([
            'id_usuario' => $docente->id_usuario,
            'id_carrera' => $carreraAsignada->id_carrera,
            'id_asignatura' => $asignatura->id_asignatura,
        ]);
        $examen = Examen::create([
            'id_asignatura' => $asignatura->id_asignatura,
            'nombre' => 'Examen de prueba',
            'fecha' => '2026-11-20',
            'hora_inicio' => '08:00',
            'duracion_minutos' => 90,
            'estado' => 'PROGRAMADO',
        ]);
        $examen->forceFill(['id_docente' => $docente->id_usuario])->save();
        $estudianteAsignado = Estudiante::create([
            'ci' => "CI{$sufijo}1",
            'nombre' => 'Ana',
            'apellido' => 'Asignada',
            'codigo_universitario' => "SIS{$sufijo}1",
            'id_carrera' => $carreraAsignada->id_carrera,
            'correo' => "ana_{$sufijo}@example.com",
            'estado' => 'ACTIVO',
        ]);
        $this->crearFotoAprobadaParaEstudiante($estudianteAsignado);
        $estudianteNoAsignado = Estudiante::create([
            'ci' => "CI{$sufijo}2",
            'nombre' => 'Luis',
            'apellido' => 'No asignado',
            'codigo_universitario' => "SIS{$sufijo}2",
            'id_carrera' => $carreraNoAsignada->id_carrera,
            'correo' => "luis_{$sufijo}@example.com",
            'estado' => 'ACTIVO',
        ]);
        $habilitacion = Habilitacion::create([
            'id_examen' => $examen->id_examen,
            'id_estudiante' => $estudianteAsignado->id_estudiante,
            'estado' => 'HABILITADO',
        ]);
        $habilitacionAjena = Habilitacion::create([
            'id_examen' => $examen->id_examen,
            'id_estudiante' => $estudianteNoAsignado->id_estudiante,
            'estado' => 'HABILITADO',
        ]);

        $headers = ['Authorization' => "Bearer {$token}"];
        $this->postJson('/api/incidencias', [
            'id_examen' => $examen->id_examen,
            'id_estudiante' => $estudianteAsignado->id_estudiante,
            'tipo' => 'OTRO',
            'descripcion' => 'Incidencia de prueba',
        ], $headers)->assertCreated();

        $this->postJson('/api/incidencias', [
            'id_examen' => $examen->id_examen,
            'id_estudiante' => $estudianteNoAsignado->id_estudiante,
            'tipo' => 'OTRO',
            'descripcion' => 'Incidencia fuera de alcance',
        ], $headers)->assertForbidden();

        $this->getJson('/api/incidencias', $headers)
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.id_estudiante', $estudianteAsignado->id_estudiante);

        $this->getJson('/api/reportes/examenes', $headers)
            ->assertOk()
            ->assertJsonCount(1);
        $this->getJson('/api/reportes/examenes/' . $examen->id_examen . '/asistencia', $headers)
            ->assertOk()
            ->assertJsonPath('resumen.habilitados', 1)
            ->assertJsonPath('data.0.id_estudiante', $estudianteAsignado->id_estudiante);

        // Registro de incidencia usando CI en vez de id_estudiante
        $this->postJson('/api/incidencias', [
            'id_examen' => $examen->id_examen,
            'id_estudiante' => $estudianteAsignado->ci,
            'tipo' => 'IDENTIFICACION',
            'descripcion' => 'Incidencia registrada mediante CI',
        ], $headers)
            ->assertCreated()
            ->assertJsonPath('id_estudiante', $estudianteAsignado->id_estudiante);

        $examen->update(['estado' => 'EN_CURSO', 'fecha' => '2026-11-20']);
        $this->travelTo(Carbon::parse('2026-11-20 08:20:00', 'America/La_Paz'));
        $habilitacion->update(['estado' => 'NO_HABILITADO']);
        $documento = ['tipo' => 'CI', 'valor' => $estudianteAsignado->ci, 'examen_id' => $examen->id_examen];
        $this->postJson('/api/verificaciones/documento', $documento, $headers)
            ->assertForbidden()->assertJsonPath('code', 'NO_HABILITADO');
        $url = "/api/habilitaciones/{$habilitacion->id_habilitacion}/autorizacion-excepcional";
        $this->postJson($url, [], $headers)->assertUnprocessable();
        $this->postJson('/api/habilitaciones/999999/autorizacion-excepcional',
            ['motivo' => 'Sin asociación'], $headers)->assertNotFound();
        $this->postJson("/api/habilitaciones/{$habilitacionAjena->id_habilitacion}/autorizacion-excepcional",
            ['motivo' => 'Revisión de documentos'], $headers)->assertForbidden();
        $this->patchJson("/api/habilitaciones/{$habilitacion->id_habilitacion}",
            ['estado' => 'HABILITADO'], $headers)->assertConflict();
        $this->postJson($url, ['motivo' => 'Revisión de documentos'], $headers)
            ->assertOk()->assertJsonPath('estado', 'HABILITADO');
        $this->postJson('/api/verificaciones/documento', $documento, $headers)
            ->assertOk()->assertJsonPath('habilitacion.habilitado', true);

        $cuentaEstudiante = Usuario::create([
            'nombre' => 'Ana', 'apellido' => 'Asignada',
            'correo' => $estudianteAsignado->correo,
            'username' => "estudiante_{$sufijo}",
            'password_hash' => $docente->password_hash,
            'id_rol' => Rol::where('nombre', 'ESTUDIANTE')->firstOrFail()->id_rol,
            'estado' => 'ACTIVO',
        ]);
        $estudianteAsignado->update(['id_usuario' => $cuentaEstudiante->id_usuario]);
        $tokenEstudiante = $cuentaEstudiante->createToken('perfil-estudiante')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/estudiante/perfil', ['Authorization' => "Bearer {$tokenEstudiante}"])
            ->assertOk()->assertJsonPath('examenes.0.estado_habilitacion', 'HABILITADO');
        $this->app['auth']->forgetGuards();
        $this->postJson($url, ['motivo' => 'Reintento'], $headers)->assertConflict();

        $auditorias = AuditLog::where('accion', 'AUTORIZACION_EXCEPCIONAL')->get();
        $this->assertCount(1, $auditorias);
        $this->assertEquals($docente->id_usuario, $auditorias[0]->id_usuario);
        $this->assertSame('Revisión de documentos', $auditorias[0]->informacion['motivo']);
        $this->assertSame(now()->toDateTimeString(), $auditorias[0]->fecha_hora->toDateTimeString());

        $conflictos = '/api/incidencias?pendientes=1&id_examen='.$examen->id_examen;
        $pendientes = $this->getJson($conflictos, $headers)->assertOk()->json('data');
        $id = $pendientes[0]['id_incidencia'];
        $this->postJson("/api/incidencias/{$id}/resolucion", ['resolucion' => 'Documentación verificada'], $headers)
            ->assertOk()->assertJsonPath('resuelto_por', $docente->id_usuario);
        $this->postJson("/api/incidencias/{$id}/resolucion", ['resolucion' => 'Reintento'], $headers)->assertConflict();
        $this->assertDatabaseHas('incidencia', ['id_incidencia' => $id, 'resolucion' => 'Documentación verificada']);
        $this->getJson($conflictos, $headers)->assertOk()->assertJsonCount(count($pendientes) - 1, 'data');

        $habilitacion->refresh()->update(['estado' => 'NO_HABILITADO']);
        $this->travelTo(Carbon::parse('2026-11-20 09:30:00', 'America/La_Paz'));
        $this->postJson($url, ['motivo' => 'Fuera de horario'], $headers)->assertConflict();
        $this->assertSame('NO_HABILITADO', $habilitacion->fresh()->estado);

        $this->travelTo(Carbon::parse('2026-11-20 07:50:00', 'America/La_Paz'));
        $examen->update(['estado' => 'PROGRAMADO']);
        $this->postJson($url, ['motivo' => 'Autorización previa al examen'], $headers)
            ->assertOk()->assertJsonPath('estado', 'HABILITADO');

        // Registro de incidencia usando código SIS
        $this->postJson('/api/incidencias', [
            'id_examen' => $examen->id_examen,
            'id_estudiante' => $estudianteAsignado->codigo_universitario,
            'tipo' => 'OTRO',
            'descripcion' => 'Incidencia registrada mediante SIS',
        ], $headers)
            ->assertCreated()
            ->assertJsonPath('id_estudiante', $estudianteAsignado->id_estudiante);
    }
}
