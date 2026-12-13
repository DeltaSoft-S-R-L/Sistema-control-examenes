<?php

namespace Tests\Feature;

use App\Models\Asignatura;
use App\Models\Carrera;
use App\Models\Facultad;
use App\Models\Permiso;
use App\Models\Rol;
use App\Models\Usuario;
use App\Utilities\PasswordHasher;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Support\SQLiteSeguroTestCase;

class ReporteDocentesPorCarreraTest extends SQLiteSeguroTestCase
{
    public function test_reporte_agrupa_materias_y_respeta_filtros_academicos_y_de_nombre(): void
    {
        $contexto = $this->crearContexto();
        Sanctum::actingAs($contexto['admin']);

        $respuesta = $this->getJson('/api/reportes/docentes?id_facultad='.$contexto['facultad']->id_facultad
            .'&id_carrera='.$contexto['carrera']->id_carrera
            .'&buscar=Quispe')
            ->assertOk()
            ->assertJsonPath('resumen.total_registros', 1)
            ->assertJsonPath('data.0.nombre_completo', 'María Quispe')
            ->assertJsonPath('data.0.carrera', 'Carrera uno')
            ->assertJsonPath('data.0.correo', 'maria.quispe@example.test')
            ->assertJsonPath('data.0.estado', 'ACTIVO');

        $asignaturas = collect($respuesta->json('data.0.asignaturas'));
        $this->assertCount(2, $asignaturas);
        $this->assertContains('MAT-REP-1 - Materia uno', $asignaturas->all());
        $this->assertContains('MAT-REP-2 - Materia dos', $asignaturas->all());

        $this->getJson('/api/reportes/docentes?id_carrera='.$contexto['carrera']->id_carrera
            .'&id_asignatura='.$contexto['materiaOtraCarrera']->id_asignatura)
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->getJson('/api/reportes/docentes?id_asignatura='.$contexto['materia']->id_asignatura)
            ->assertOk()
            ->assertJsonPath('resumen.total_registros', 1)
            ->assertJsonCount(1, 'data.0.asignaturas');
    }

    public function test_incluye_docentes_sin_asignaciones_en_el_reporte_general(): void
    {
        $contexto = $this->crearContexto();
        DB::table('docente_asignatura')->where('id_usuario', $contexto['docente']->id_usuario)->delete();
        Sanctum::actingAs($contexto['admin']);

        $this->getJson('/api/reportes/docentes?buscar=Quispe')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.nombre_completo', 'María Quispe')
            ->assertJsonPath('data.0.carrera', null)
            ->assertJsonPath('data.0.asignaturas', []);

        $this->getJson('/api/reportes/docentes?id_carrera='.$contexto['carrera']->id_carrera)
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_el_reporte_solo_esta_disponible_para_usuarios_con_permiso_administrativo(): void
    {
        $contexto = $this->crearContexto();
        Sanctum::actingAs($contexto['docente']);

        $this->getJson('/api/reportes/docentes')->assertForbidden();
    }

    private function crearContexto(): array
    {
        $permiso = Permiso::create([
            'nombre' => 'GESTIONAR_USUARIOS',
            'descripcion' => 'Permite gestionar usuarios',
        ]);
        $rolAdmin = Rol::create(['nombre' => 'ADMINISTRADOR', 'descripcion' => 'Administrador']);
        $rolAdmin->permisos()->attach($permiso->id_permiso);
        $rolDocente = Rol::create(['nombre' => 'DOCENTE', 'descripcion' => 'Docente']);

        $admin = Usuario::create([
            'nombre' => 'Administradora',
            'apellido' => 'Principal',
            'correo' => 'admin.reporte@example.test',
            'username' => 'admin_reporte',
            'password_hash' => PasswordHasher::hash('Clave123!'),
            'id_rol' => $rolAdmin->id_rol,
            'estado' => 'ACTIVO',
        ]);
        $docente = Usuario::create([
            'nombre' => 'María',
            'apellido' => 'Quispe',
            'correo' => 'maria.quispe@example.test',
            'username' => 'maria_quispe_reporte',
            'password_hash' => PasswordHasher::hash('Clave123!'),
            'id_rol' => $rolDocente->id_rol,
            'estado' => 'ACTIVO',
        ]);

        $facultad = Facultad::create(['codigo' => 'REP-1', 'nombre' => 'Facultad uno']);
        $facultadOtra = Facultad::create(['codigo' => 'REP-2', 'nombre' => 'Facultad dos']);
        $carrera = Carrera::create([
            'id_facultad' => $facultad->id_facultad,
            'codigo' => 'C-REP-1',
            'nombre' => 'Carrera uno',
        ]);
        $carreraOtra = Carrera::create([
            'id_facultad' => $facultadOtra->id_facultad,
            'codigo' => 'C-REP-2',
            'nombre' => 'Carrera dos',
        ]);
        $materia = Asignatura::create(['codigo' => 'MAT-REP-1', 'nombre' => 'Materia uno']);
        $materiaDos = Asignatura::create(['codigo' => 'MAT-REP-2', 'nombre' => 'Materia dos']);
        $materiaOtraCarrera = Asignatura::create(['codigo' => 'MAT-REP-3', 'nombre' => 'Materia tres']);
        $materia->carreras()->attach($carrera->id_carrera);
        $materiaDos->carreras()->attach($carrera->id_carrera);
        $materiaOtraCarrera->carreras()->attach($carreraOtra->id_carrera);

        DB::table('docente_asignatura')->insert([
            ['id_usuario' => $docente->id_usuario, 'id_carrera' => $carrera->id_carrera, 'id_asignatura' => $materia->id_asignatura],
            ['id_usuario' => $docente->id_usuario, 'id_carrera' => $carrera->id_carrera, 'id_asignatura' => $materiaDos->id_asignatura],
            ['id_usuario' => $docente->id_usuario, 'id_carrera' => $carreraOtra->id_carrera, 'id_asignatura' => $materiaOtraCarrera->id_asignatura],
        ]);

        return compact('admin', 'docente', 'facultad', 'carrera', 'materia', 'materiaOtraCarrera');
    }
}
