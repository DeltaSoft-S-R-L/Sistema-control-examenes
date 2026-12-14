<?php

namespace Tests\Feature;

use App\Models\Asignatura;
use App\Models\Carrera;
use App\Models\Facultad;
use App\Models\Rol;
use App\Models\Usuario;
use App\Utilities\PasswordHasher;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Support\SQLiteSeguroTestCase;

class ExamenFotoRequeridaTest extends SQLiteSeguroTestCase
{
    public function test_docente_configura_el_requisito_de_foto_al_crear_y_actualizar_un_examen(): void
    {
        $contexto = $this->crearContextoDocente();
        Sanctum::actingAs($contexto['docente']);

        $creado = $this->postJson('/api/examenes', [
            'id_asignatura' => $contexto['asignatura']->id_asignatura,
            'nombre' => 'Parcial con fotografía',
            'fecha' => '2099-12-31',
            'hora_inicio' => '08:00',
            'duracion_minutos' => 90,
            'estado' => 'PROGRAMADO',
            'requiere_foto' => true,
            'id_docente' => null,
        ])
            ->assertCreated()
            ->assertJsonPath('examen.requiere_foto', true);

        $idExamen = $creado->json('examen.id_examen');

        $this->putJson('/api/examenes/'.$idExamen, ['requiere_foto' => false, 'id_docente' => null])
            ->assertOk()
            ->assertJsonPath('examen.requiere_foto', false);

        $this->assertDatabaseHas('examen', [
            'id_examen' => $idExamen,
            'id_docente' => $contexto['docente']->id_usuario,
            'requiere_foto' => false,
        ]);
    }

    public function test_el_requisito_de_foto_es_opcional_y_por_defecto_desactivado(): void
    {
        $contexto = $this->crearContextoDocente();
        Sanctum::actingAs($contexto['docente']);

        $this->postJson('/api/examenes', [
            'id_asignatura' => $contexto['asignatura']->id_asignatura,
            'nombre' => 'Parcial sin requisito adicional',
            'fecha' => '2099-12-31',
            'hora_inicio' => '10:00',
            'duracion_minutos' => 90,
            'estado' => 'PROGRAMADO',
        ])
            ->assertCreated()
            ->assertJsonPath('examen.requiere_foto', false);
    }

    private function crearContextoDocente(): array
    {
        $rol = Rol::create(['nombre' => 'DOCENTE', 'descripcion' => 'Docente']);
        $docente = Usuario::create([
            'nombre' => 'Docente',
            'apellido' => 'Fotografía',
            'correo' => 'docente.foto.examen@example.test',
            'username' => 'docente_foto_examen',
            'password_hash' => PasswordHasher::hash('Clave123!'),
            'id_rol' => $rol->id_rol,
            'estado' => 'ACTIVO',
        ]);
        $facultad = Facultad::create(['codigo' => 'FFOT', 'nombre' => 'Facultad de prueba']);
        $carrera = Carrera::create([
            'id_facultad' => $facultad->id_facultad,
            'codigo' => 'CFOT',
            'nombre' => 'Carrera de prueba',
        ]);
        $asignatura = Asignatura::create(['codigo' => 'FOT-01', 'nombre' => 'Materia con foto']);
        $asignatura->carreras()->attach($carrera->id_carrera);

        DB::table('docente_asignatura')->insert([
            'id_usuario' => $docente->id_usuario,
            'id_carrera' => $carrera->id_carrera,
            'id_asignatura' => $asignatura->id_asignatura,
        ]);

        return compact('docente', 'asignatura');
    }
}
