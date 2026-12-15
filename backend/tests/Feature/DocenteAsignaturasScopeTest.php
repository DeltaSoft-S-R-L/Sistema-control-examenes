<?php

namespace Tests\Feature;

use App\Models\Asignatura;
use App\Models\Carrera;
use App\Models\Examen;
use App\Models\Estudiante;
use App\Models\Facultad;
use App\Models\Rol;
use App\Models\Usuario;
use App\Utilities\PasswordHasher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DocenteAsignaturasScopeTest extends TestCase
{
    use RefreshDatabase;

    public function test_docente_solo_ve_sus_asignaturas_en_el_catalogo_y_admin_ve_todas(): void
    {
        $rolAdmin = Rol::create(['nombre' => 'ADMINISTRADOR', 'descripcion' => 'Administrador']);
        $rolDocente = Rol::create(['nombre' => 'DOCENTE', 'descripcion' => 'Docente']);

        $admin = Usuario::create([
            'nombre' => 'Admin',
            'apellido' => 'Sistema',
            'correo' => 'admin.asig@test.bo',
            'username' => 'admin_asig',
            'password_hash' => PasswordHasher::hash('Clave123!'),
            'id_rol' => $rolAdmin->id_rol,
            'estado' => 'ACTIVO',
        ]);

        $docente = Usuario::create([
            'nombre' => 'Docente',
            'apellido' => 'Prueba',
            'correo' => 'docente.asig@test.bo',
            'username' => 'docente_asig',
            'password_hash' => PasswordHasher::hash('Clave123!'),
            'id_rol' => $rolDocente->id_rol,
            'estado' => 'ACTIVO',
        ]);

        $facultad = Facultad::create(['codigo' => 'FCYT', 'nombre' => 'Tecnologia']);
        $carrera = Carrera::create([
            'codigo' => 'INF',
            'nombre' => 'Informatica',
            'id_facultad' => $facultad->id_facultad,
        ]);

        $propia = Asignatura::create(['codigo' => 'INF-101', 'nombre' => 'Algebra I']);
        $ajena = Asignatura::create(['codigo' => 'INF-202', 'nombre' => 'Base de Datos II']);

        DB::table('carrera_asignatura')->insert([
            ['id_carrera' => $carrera->id_carrera, 'id_asignatura' => $propia->id_asignatura],
            ['id_carrera' => $carrera->id_carrera, 'id_asignatura' => $ajena->id_asignatura],
        ]);

        DB::table('docente_asignatura')->insert([
            'id_usuario' => $docente->id_usuario,
            'id_carrera' => $carrera->id_carrera,
            'id_asignatura' => $propia->id_asignatura,
        ]);

        $this->actingAs($docente)
            ->getJson('/api/asignaturas')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id_asignatura', $propia->id_asignatura);

        $this->actingAs($admin)
            ->getJson('/api/asignaturas')
            ->assertOk()
            ->assertJsonCount(2);

        $segunda = Asignatura::create(['codigo' => 'INF-303', 'nombre' => 'Programación']);
        $segunda->carreras()->attach($carrera->id_carrera);
        DB::table('docente_asignatura')->insert([
            'id_usuario' => $docente->id_usuario,
            'id_carrera' => $carrera->id_carrera,
            'id_asignatura' => $segunda->id_asignatura,
        ]);
        $this->actingAs($docente)->getJson('/api/docente/mis-materias')
            ->assertOk()->assertJsonCount(2, 'materias')
            ->assertJsonPath('materias.0.nombre', $propia->nombre);

        foreach ([$propia, $segunda, $ajena] as $index => $materia) {
            $examen = Examen::create([
                'id_asignatura' => $materia->id_asignatura,
                'nombre' => $materia->nombre,
                'fecha' => '2026-12-21',
                'hora_inicio' => '08:00',
                'duracion_minutos' => 90,
                'estado' => 'PROGRAMADO',
            ]);
            $examen->forceFill(['id_docente' => $docente->id_usuario])->save();
            $estudiante = Estudiante::create([
                'ci' => (string) (1234000 + $index),
                'codigo_universitario' => (string) (20260000 + $index),
                'nombre' => 'Estudiante',
                'apellido' => $materia->nombre,
                'correo' => "estudiante{$index}@example.test",
                'id_carrera' => $carrera->id_carrera,
                'estado' => 'ACTIVO',
            ]);
            $estudiante->asignaturas()->attach($materia->id_asignatura);
            DB::table('padron_docente')->insert([
                'id_docente' => $docente->id_usuario,
                'id_estudiante' => $estudiante->id_estudiante,
                'id_asignatura' => $materia->id_asignatura,
            ]);
            $filtro = 'id_asignatura=' . $materia->id_asignatura;
            $total = $materia->is($ajena) ? 0 : 1;

            $resultadosExamenes = $this->getJson("/api/examenes?{$filtro}")->assertOk()
                ->assertJsonPath('total', $total)->assertJsonCount($total, 'data');
            $resultadosEstudiantes = $this->getJson("/api/estudiantes?{$filtro}")->assertOk()
                ->assertJsonPath('total', $total)->assertJsonCount($total, 'data');

            if ($total === 1) {
                $resultadosExamenes->assertJsonPath('data.0.id_examen', $examen->id_examen);
                $resultadosEstudiantes->assertJsonPath('data.0.id_estudiante', $estudiante->id_estudiante);
            }

            $this->getJson("/api/reportes/examenes?{$filtro}")->assertOk()->assertJsonCount($total);
            $this->getJson("/api/reportes/general?categoria=examenes&{$filtro}")->assertOk()
                ->assertJsonPath('resumen.total_registros', $total);
        }

        $this->getJson('/api/examenes')
            ->assertOk()->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.id_asignatura', $propia->id_asignatura);

        $sinMaterias = $docente->replicate()->fill([
            'correo' => 'docente.sin.materias@example.test',
            'username' => 'docente_sin_materias',
        ]);
        $sinMaterias->save();
        $this->actingAs($sinMaterias)->getJson('/api/examenes')
            ->assertOk()->assertJsonPath('total', 0);

        DB::table('docente_asignatura')->insert([
            'id_usuario' => $sinMaterias->id_usuario,
            'id_carrera' => $carrera->id_carrera,
            'id_asignatura' => $propia->id_asignatura,
        ]);
        $propio = Examen::where('id_asignatura', $propia->id_asignatura)->firstOrFail();
        $otro = $propio->replicate();
        $otro->forceFill([
            'nombre' => 'Examen de otro docente de la misma materia',
            'id_docente' => $sinMaterias->id_usuario,
        ])->save();
        $legado = $propio->replicate();
        $legado->forceFill(['nombre' => 'Examen sin titular', 'id_docente' => null])->save();

        foreach ([[$docente, $propio, $otro], [$sinMaterias, $otro, $propio]] as [$usuario, $permitido, $ajeno]) {
            $this->actingAs($usuario)->getJson("/api/examenes?id_asignatura={$propia->id_asignatura}")
                ->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.id_examen', $permitido->id_examen);
            $this->getJson("/api/examenes/{$permitido->id_examen}")->assertOk();
            $this->getJson("/api/examenes/{$ajeno->id_examen}")->assertForbidden();
            $this->patchJson("/api/examenes/{$ajeno->id_examen}", ['nombre' => 'Cambio ajeno'])->assertForbidden();
            $this->deleteJson("/api/examenes/{$ajeno->id_examen}")->assertForbidden();
            $this->getJson("/api/examenes/{$ajeno->id_examen}/normas")->assertForbidden();
            $this->getJson("/api/examenes/{$ajeno->id_examen}/auditoria")->assertForbidden();
            $this->getJson("/api/reportes/examenes/{$ajeno->id_examen}/asistencia")->assertForbidden();
            $this->getJson("/api/examenes/{$legado->id_examen}")->assertForbidden();
        }
    }

    public function test_examenes_soporta_per_page_personalizado_hasta_100(): void
    {
        $rolAdmin = Rol::create(['nombre' => 'ADMINISTRADOR', 'descripcion' => 'Administrador']);
        $admin = Usuario::create([
            'nombre' => 'Admin',
            'apellido' => 'Pag',
            'correo' => 'admin.pag@test.bo',
            'username' => 'admin_pag',
            'password_hash' => PasswordHasher::hash('Clave123!'),
            'id_rol' => $rolAdmin->id_rol,
            'estado' => 'ACTIVO',
        ]);

        $rolDocente = Rol::create(['nombre' => 'DOCENTE', 'descripcion' => 'Docente']);
        $docente = Usuario::create([
            'nombre' => 'Docente',
            'apellido' => 'Pag',
            'correo' => 'docente.pag@test.bo',
            'username' => 'docente_pag',
            'password_hash' => PasswordHasher::hash('Clave123!'),
            'id_rol' => $rolDocente->id_rol,
            'estado' => 'ACTIVO',
        ]);

        $facultad = Facultad::create(['codigo' => 'FCYT', 'nombre' => 'Tecnologia']);
        $carrera = Carrera::create([
            'codigo' => 'INF',
            'nombre' => 'Informatica',
            'id_facultad' => $facultad->id_facultad,
        ]);
        $asignatura = Asignatura::create(['codigo' => 'MAT-100', 'nombre' => 'Calculo']);
        $asignatura->carreras()->attach($carrera->id_carrera);
        DB::table('docente_asignatura')->insert([
            'id_usuario' => $docente->id_usuario,
            'id_carrera' => $carrera->id_carrera,
            'id_asignatura' => $asignatura->id_asignatura,
        ]);

        for ($i = 1; $i <= 25; $i++) {
            $examen = Examen::create([
                'id_asignatura' => $asignatura->id_asignatura,
                'nombre' => "Examen {$i}",
                'fecha' => '2026-12-01',
                'hora_inicio' => '08:00:00',
                'duracion_minutos' => 90,
                'estado' => 'PROGRAMADO',
            ]);
            $examen->forceFill(['id_docente' => $docente->id_usuario])->save();
        }

        $this->actingAs($docente)
            ->getJson('/api/examenes?per_page=100')
            ->assertOk()
            ->assertJsonPath('per_page', 100)
            ->assertJsonCount(25, 'data');

        $this->actingAs($docente)
            ->getJson('/api/examenes?per_page=500')
            ->assertOk()
            ->assertJsonPath('per_page', 100);

        $this->actingAs($admin)
            ->getJson('/api/examenes?per_page=100')
            ->assertForbidden();
    }
}
