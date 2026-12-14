<?php

namespace Tests\Feature;

use App\Models\Ambiente;
use App\Models\AsignacionAmbiente;
use App\Models\Asignatura;
use App\Models\Carrera;
use App\Models\Estudiante;
use App\Models\EstudianteFoto;
use App\Models\Examen;
use App\Models\Facultad;
use App\Models\Habilitacion;
use App\Models\Rol;
use App\Models\Usuario;
use App\Utilities\PasswordHasher;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Support\SQLiteSeguroTestCase;

class HabilitacionDocenteAlcanceTest extends SQLiteSeguroTestCase
{
    public function test_indice_devuelve_solo_estudiantes_de_la_carrera_asignada_y_carga_contexto(): void
    {
        $contexto = $this->crearContextoDocente();
        Sanctum::actingAs($contexto['docente']);

        $examen = $this->crearExamen($contexto['asignatura']);
        $examen->forceFill(['id_docente' => $contexto['docente']->id_usuario])->save();
        $estudianteVisible = $this->crearEstudiante($contexto['carrera'], '10001', 'Visible');
        $otraFacultad = Facultad::create(['codigo' => 'FOTR', 'nombre' => 'Otra facultad']);
        $otraCarrera = Carrera::create([
            'id_facultad' => $otraFacultad->id_facultad,
            'codigo' => 'COTR',
            'nombre' => 'Otra carrera',
        ]);
        $estudianteOculto = $this->crearEstudiante($otraCarrera, '10002', 'Oculto');

        EstudianteFoto::create([
            'id_estudiante' => $estudianteVisible->id_estudiante,
            'cloudinary_public_id' => 'foto-de-prueba',
            'cloudinary_type' => 'authenticated',
            'estado_validacion' => 'APROBADA',
        ]);
        $ambiente = Ambiente::create([
            'codigo' => 'AULA-4',
            'nombre' => 'Aula 4',
            'capacidad' => 30,
            'estado' => 'DISPONIBLE',
        ]);
        $asignacion = AsignacionAmbiente::create([
            'id_examen' => $examen->id_examen,
            'id_ambiente' => $ambiente->id_ambiente,
        ]);

        $visible = $this->crearHabilitacion($estudianteVisible, $examen, $asignacion);
        $this->crearHabilitacion($estudianteOculto, $examen);

        $this->getJson('/api/habilitaciones?id_examen='.$examen->id_examen)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id_habilitacion', $visible->id_habilitacion)
            ->assertJsonPath('data.0.estudiante.id_estudiante', $estudianteVisible->id_estudiante)
            ->assertJsonPath('data.0.estudiante.foto.estado_validacion', 'APROBADA')
            ->assertJsonPath('data.0.asignacion_ambiente.ambiente.nombre', 'Aula 4');
    }

    public function test_docente_no_puede_consultar_habilitaciones_de_materias_o_estudiantes_ajenos(): void
    {
        $contexto = $this->crearContextoDocente();
        Sanctum::actingAs($contexto['docente']);

        $examenAjeno = $this->crearExamen($contexto['asignaturaAjena']);
        $this->getJson('/api/habilitaciones?id_examen='.$examenAjeno->id_examen)->assertForbidden();
        $this->getJson('/api/habilitaciones')->assertUnprocessable();

        $examenPropio = $this->crearExamen($contexto['asignatura']);
        $examenPropio->forceFill(['id_docente' => $contexto['docente']->id_usuario])->save();
        $otraFacultad = Facultad::create(['codigo' => 'FOTR', 'nombre' => 'Otra facultad']);
        $otraCarrera = Carrera::create([
            'id_facultad' => $otraFacultad->id_facultad,
            'codigo' => 'COTR',
            'nombre' => 'Otra carrera',
        ]);
        $ajeno = $this->crearEstudiante($otraCarrera, '10003', 'Ajeno');
        $habilitacionAjena = $this->crearHabilitacion($ajeno, $examenPropio);

        $this->getJson('/api/habilitaciones/'.$habilitacionAjena->id_habilitacion)->assertForbidden();
    }

    private function crearContextoDocente(): array
    {
        $rol = Rol::create(['nombre' => 'DOCENTE', 'descripcion' => 'Docente']);
        $docente = Usuario::create([
            'nombre' => 'Docente',
            'apellido' => 'Habilitaciones',
            'correo' => 'docente.habilitaciones@example.test',
            'username' => 'docente_habilitaciones',
            'password_hash' => PasswordHasher::hash('Clave123!'),
            'id_rol' => $rol->id_rol,
            'estado' => 'ACTIVO',
        ]);
        $facultad = Facultad::create(['codigo' => 'FHAB', 'nombre' => 'Facultad habilitaciones']);
        $carrera = Carrera::create([
            'id_facultad' => $facultad->id_facultad,
            'codigo' => 'CHAB',
            'nombre' => 'Carrera habilitaciones',
        ]);
        $asignatura = Asignatura::create(['codigo' => 'HAB-AUT', 'nombre' => 'Materia asignada']);
        $asignaturaAjena = Asignatura::create(['codigo' => 'HAB-AJE', 'nombre' => 'Materia ajena']);
        $asignatura->carreras()->attach($carrera->id_carrera);
        $asignaturaAjena->carreras()->attach($carrera->id_carrera);

        DB::table('docente_asignatura')->insert([
            'id_usuario' => $docente->id_usuario,
            'id_carrera' => $carrera->id_carrera,
            'id_asignatura' => $asignatura->id_asignatura,
        ]);

        return compact('docente', 'carrera', 'asignatura', 'asignaturaAjena');
    }

    private function crearExamen(Asignatura $asignatura): Examen
    {
        return Examen::create([
            'id_asignatura' => $asignatura->id_asignatura,
            'nombre' => 'Examen de alcance docente',
            'fecha' => '2026-12-15',
            'hora_inicio' => '09:00',
            'duracion_minutos' => 90,
            'estado' => 'PROGRAMADO',
        ]);
    }

    private function crearEstudiante(Carrera $carrera, string $sufijo, string $nombre): Estudiante
    {
        return Estudiante::create([
            'ci' => 'CI'.$sufijo,
            'codigo_universitario' => 'SIS'.$sufijo,
            'nombre' => $nombre,
            'apellido' => 'Prueba',
            'id_carrera' => $carrera->id_carrera,
            'correo' => strtolower($nombre).'.'.$sufijo.'@example.test',
            'estado' => 'ACTIVO',
        ]);
    }

    private function crearHabilitacion(
        Estudiante $estudiante,
        Examen $examen,
        ?AsignacionAmbiente $asignacion = null
    ): Habilitacion {
        return Habilitacion::create([
            'id_estudiante' => $estudiante->id_estudiante,
            'id_examen' => $examen->id_examen,
            'id_asignacion_ambiente' => $asignacion?->id_asignacion_ambiente,
            'estado' => 'HABILITADO',
        ]);
    }
}
