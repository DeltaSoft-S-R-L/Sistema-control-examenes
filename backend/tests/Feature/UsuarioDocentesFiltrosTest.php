<?php

namespace Tests\Feature;

use App\Models\Asignatura;
use App\Models\Carrera;
use App\Models\Examen;
use App\Models\Facultad;
use App\Models\Permiso;
use App\Models\Rol;
use App\Models\Usuario;
use App\Utilities\PasswordHasher;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Support\SQLiteSeguroTestCase;

class UsuarioDocentesFiltrosTest extends SQLiteSeguroTestCase
{
    public function test_filtra_docentes_por_asignaciones_sin_duplicar_y_busca_nombre_o_apellido(): void
    {
        $contexto = $this->crearContexto();
        Sanctum::actingAs($contexto['admin']);

        $facultad = $contexto['facultad'];
        $carrera = $contexto['carrera'];
        $materia = $contexto['materia'];

        $this->getJson('/api/usuarios?rol='.$contexto['idRolDocente'].'&id_facultad='.$facultad->id_facultad)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id_usuario', $contexto['docente']->id_usuario);

        $this->getJson('/api/usuarios?rol='.$contexto['idRolDocente']
            .'&id_facultad='.$facultad->id_facultad
            .'&id_carrera='.$carrera->id_carrera
            .'&id_asignatura='.$materia->id_asignatura
            .'&buscar=Quispe')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.apellido', 'Quispe');

        // La materia existe en las asignaciones del docente, pero en otra carrera.
        // Los filtros combinados deben coincidir en la misma asignación.
        $this->getJson('/api/usuarios?rol='.$contexto['idRolDocente']
            .'&id_carrera='.$carrera->id_carrera
            .'&id_asignatura='.$contexto['materiaOtraCarrera']->id_asignatura)
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_filtra_controladores_por_la_materia_de_sus_examenes(): void
    {
        $contexto = $this->crearContexto();
        $rol = Rol::create(['nombre' => 'CONTROL_INGRESO', 'descripcion' => 'Control de ingreso']);
        $controlador = Usuario::create([
            'nombre' => 'Ana',
            'apellido' => 'Control',
            'correo' => 'control.filtros@example.test',
            'username' => 'ana_control_filtros',
            'password_hash' => PasswordHasher::hash('Clave123!'),
            'id_rol' => $rol->id_rol,
            'estado' => 'ACTIVO',
        ]);
        $examen = Examen::create([
            'id_asignatura' => $contexto['materia']->id_asignatura,
            'nombre' => 'Examen para filtros',
            'fecha' => '2027-01-10',
            'hora_inicio' => '08:00',
            'duracion_minutos' => 60,
            'estado' => 'PROGRAMADO',
        ]);
        $this->asignarControladorDePrueba($controlador, $examen);
        Sanctum::actingAs($contexto['admin']);

        $ruta = '/api/usuarios?rol='.$rol->id_rol
            .'&id_facultad='.$contexto['facultad']->id_facultad
            .'&id_carrera='.$contexto['carrera']->id_carrera;

        $this->getJson($ruta.'&id_asignatura='.$contexto['materia']->id_asignatura)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id_usuario', $controlador->id_usuario);

        $this->getJson($ruta.'&id_asignatura='.$contexto['materiaOtraCarrera']->id_asignatura)
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $examen->delete();
        $this->getJson($ruta)->assertOk()->assertJsonCount(0, 'data');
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
            'correo' => 'admin.filtros@example.test',
            'username' => 'admin_filtros',
            'password_hash' => PasswordHasher::hash('Clave123!'),
            'id_rol' => $rolAdmin->id_rol,
            'estado' => 'ACTIVO',
        ]);
        $docente = Usuario::create([
            'nombre' => 'María',
            'apellido' => 'Quispe',
            'correo' => 'maria.quispe@example.test',
            'username' => 'maria_quispe',
            'password_hash' => PasswordHasher::hash('Clave123!'),
            'id_rol' => $rolDocente->id_rol,
            'estado' => 'ACTIVO',
        ]);
        $docenteOtraCarrera = Usuario::create([
            'nombre' => 'Luis',
            'apellido' => 'Rojas',
            'correo' => 'luis.rojas@example.test',
            'username' => 'luis_rojas',
            'password_hash' => PasswordHasher::hash('Clave123!'),
            'id_rol' => $rolDocente->id_rol,
            'estado' => 'ACTIVO',
        ]);

        $facultad = Facultad::create(['codigo' => 'FILT-1', 'nombre' => 'Facultad uno']);
        $facultadOtra = Facultad::create(['codigo' => 'FILT-2', 'nombre' => 'Facultad dos']);
        $carrera = Carrera::create([
            'id_facultad' => $facultad->id_facultad,
            'codigo' => 'C-FILT-1',
            'nombre' => 'Carrera uno',
        ]);
        $carreraOtra = Carrera::create([
            'id_facultad' => $facultadOtra->id_facultad,
            'codigo' => 'C-FILT-2',
            'nombre' => 'Carrera dos',
        ]);
        $materia = Asignatura::create(['codigo' => 'MAT-FILT-1', 'nombre' => 'Materia uno']);
        $materiaDos = Asignatura::create(['codigo' => 'MAT-FILT-2', 'nombre' => 'Materia dos']);
        $materiaOtraCarrera = Asignatura::create(['codigo' => 'MAT-FILT-3', 'nombre' => 'Materia tres']);
        $materia->carreras()->attach($carrera->id_carrera);
        $materiaDos->carreras()->attach($carrera->id_carrera);
        $materiaOtraCarrera->carreras()->attach($carreraOtra->id_carrera);

        DB::table('docente_asignatura')->insert([
            ['id_usuario' => $docente->id_usuario, 'id_carrera' => $carrera->id_carrera, 'id_asignatura' => $materia->id_asignatura],
            ['id_usuario' => $docente->id_usuario, 'id_carrera' => $carrera->id_carrera, 'id_asignatura' => $materiaDos->id_asignatura],
            ['id_usuario' => $docente->id_usuario, 'id_carrera' => $carreraOtra->id_carrera, 'id_asignatura' => $materiaOtraCarrera->id_asignatura],
            ['id_usuario' => $docenteOtraCarrera->id_usuario, 'id_carrera' => $carreraOtra->id_carrera, 'id_asignatura' => $materiaOtraCarrera->id_asignatura],
        ]);

        return [
            'admin' => $admin,
            'docente' => $docente,
            'facultad' => $facultad,
            'carrera' => $carrera,
            'materia' => $materia,
            'materiaOtraCarrera' => $materiaOtraCarrera,
            'idRolDocente' => $rolDocente->id_rol,
        ];
    }
}
