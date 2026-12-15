<?php

namespace Tests\Feature;

use App\Models\Asignatura;
use App\Models\Carrera;
use App\Models\Estudiante;
use App\Models\Facultad;
use App\Models\Rol;
use App\Models\Usuario;
use App\Utilities\PasswordHasher;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Support\SQLiteSeguroTestCase;

class ImportarEstudiantesDocenteTest extends SQLiteSeguroTestCase
{
    public function test_docente_importa_materia_autorizada_y_reimporta_sin_duplicar(): void
    {
        $contexto = $this->crearContextoDocente();
        Sanctum::actingAs($contexto['docente']);

        $existente = Estudiante::create([
            'ci' => '71827364',
            'codigo_universitario' => '202600701',
            'nombre' => 'Ana',
            'apellido' => 'Quispe',
            'id_carrera' => $contexto['carrera']->id_carrera,
            'correo' => 'ana.importada@example.test',
            'estado' => 'ACTIVO',
        ]);
        $csv = implode("\n", [
            'ci,codigo_universitario,nombre,apellido,correo,estado,carrera,asignaturas',
            '71827364,202600701,Ana,Quispe,ana.importada@example.test,ACTIVO,CDOC,MAT-AUT',
        ]) . "\n";

        $primera = $this->importarCsv($csv, $contexto['asignaturaAutorizada']->id_asignatura);
        $primera->assertOk()->assertJson([
            'importados' => 1,
            'ya_asociados' => 0,
            'errores' => [],
        ]);

        $segunda = $this->importarCsv($csv, $contexto['asignaturaAutorizada']->id_asignatura);
        $segunda->assertOk()->assertJson([
            'importados' => 0,
            'ya_asociados' => 1,
            'errores' => [],
        ]);

        $this->assertSame(1, Estudiante::where('codigo_universitario', '202600701')->count());
        $this->assertSame(1, Usuario::where('username', '202600701')->count());
        $this->assertSame(
            1,
            DB::table('estudiante_asignatura')
                ->where('id_estudiante', $existente->id_estudiante)
                ->where('id_asignatura', $contexto['asignaturaAutorizada']->id_asignatura)
                ->count()
        );
    }

    public function test_docente_no_importa_estudiantes_a_una_materia_ajena(): void
    {
        $contexto = $this->crearContextoDocente();
        Sanctum::actingAs($contexto['docente']);

        $csv = implode("\n", [
            'ci,codigo_universitario,nombre,apellido,correo,estado,carrera,asignaturas',
            '61728354,202600702,Luis,Rojas,luis.ajeno@example.test,ACTIVO,CDOC,MAT-AJENA',
        ]) . "\n";

        $response = $this->importarCsv($csv, $contexto['asignaturaAutorizada']->id_asignatura);

        $response->assertOk()
            ->assertJsonPath('importados', 0)
            ->assertJsonCount(1, 'errores')
            ->assertJsonPath('errores.0.fila', 2);
        $this->assertSame(0, Estudiante::where('codigo_universitario', '202600702')->count());
        $this->assertSame(0, Usuario::where('username', '202600702')->count());
    }

    public function test_verificar_csv_muestra_existentes_nuevos_y_duplicados_sin_escribir(): void
    {
        $contexto = $this->crearContextoDocente();
        Sanctum::actingAs($contexto['docente']);

        $existente = Estudiante::create([
            'ci' => '71827365',
            'codigo_universitario' => '202600704',
            'nombre' => 'Rosa',
            'apellido' => 'Mamani',
            'id_carrera' => $contexto['carrera']->id_carrera,
            'correo' => 'rosa.existente@example.test',
            'estado' => 'ACTIVO',
        ]);
        $nuevo = '91827364,202600703,Luis,Rojas,luis.nuevo@example.test,ACTIVO,CDOC,MAT-AUT';
        $existenteCsv = '71827365,202600704,Rosa,Mamani,rosa.existente@example.test,ACTIVO,CDOC,MAT-AUT';
        $invalido = '61728356,202600705,Elena,Choque,correo-invalido,ACTIVO,CDOC,MAT-AUT';
        $csv = implode("\n", [
            'ci,codigo_universitario,nombre,apellido,correo,estado,carrera,asignaturas',
            $nuevo,
            $nuevo,
            $existenteCsv,
            $invalido,
        ]) . "\n";

        $response = $this->importarCsv(
            $csv,
            $contexto['asignaturaAutorizada']->id_asignatura,
            '/api/estudiantes/importar/verificar'
        );

        $response->assertOk()
            ->assertJsonPath('message', 'Verificación completada. No se guardaron cambios.')
            ->assertJsonPath('materia_destino.codigo', 'MAT-AUT')
            ->assertJsonPath('resumen.total_registros', 4)
            ->assertJsonPath('resumen.nuevos', 1)
            ->assertJsonPath('resumen.existentes', 1)
            ->assertJsonPath('resumen.previamente_asociados', 0)
            ->assertJsonPath('resumen.duplicados', 1)
            ->assertJsonPath('resumen.incorrectos', 1)
            ->assertJsonPath('resumen.con_errores', 2)
            ->assertJsonPath('resumen.importables', 2)
            ->assertJsonPath('resumen.validos_para_importar', 2)
            ->assertJsonPath('data.0.estado', 'NUEVO')
            ->assertJsonPath('data.1.estado', 'DUPLICADO')
            ->assertJsonPath('data.2.estado', 'EXISTENTE')
            ->assertJsonPath('data.3.estado', 'ERROR');

        $this->assertSame(0, Estudiante::where('codigo_universitario', '202600703')->count());
        $this->assertSame(1, Estudiante::where('id_estudiante', $existente->id_estudiante)->count());
        $this->assertSame(0, Usuario::whereIn('username', ['202600703', '202600704'])->count());
        $this->assertSame(0, DB::table('estudiante_asignatura')->where('id_estudiante', $existente->id_estudiante)->count());
    }

    public function test_detecta_duplicados_por_ci_sis_y_correo_en_el_mismo_csv(): void
    {
        $contexto = $this->crearContextoDocente();
        Sanctum::actingAs($contexto['docente']);
        $csv = implode("\n", [
            'ci,codigo_universitario,nombre,apellido,correo,estado,carrera,asignaturas',
            '11827361,202600801,Ana,Rojas,compartido@example.test,ACTIVO,CDOC,MAT-AUT',
            '11827361,202600802,Luis,Vega,luis@example.test,ACTIVO,CDOC,MAT-AUT',
            '11827362,202600801,Elena,Paz,elena@example.test,ACTIVO,CDOC,MAT-AUT',
            '11827363,202600803,Carlos,Ríos,COMPARTIDO@example.test,ACTIVO,CDOC,MAT-AUT',
        ])."\n";

        $this->importarCsv(
            $csv,
            $contexto['asignaturaAutorizada']->id_asignatura,
            '/api/estudiantes/importar/verificar'
        )->assertOk()
            ->assertJsonPath('resumen.total_registros', 4)
            ->assertJsonPath('resumen.nuevos', 1)
            ->assertJsonPath('resumen.duplicados', 3)
            ->assertJsonPath('data.1.estado', 'DUPLICADO')
            ->assertJsonPath('data.2.estado', 'DUPLICADO')
            ->assertJsonPath('data.3.estado', 'DUPLICADO');

        $this->assertSame(0, Estudiante::count());
        $this->assertSame(0, Usuario::whereIn('username', ['202600801', '202600802', '202600803'])->count());
    }

    public function test_detecta_inconsistencias_de_correo_y_no_sobrescribe_datos_existentes(): void
    {
        $contexto = $this->crearContextoDocente();
        Sanctum::actingAs($contexto['docente']);
        $existente = Estudiante::create([
            'ci' => '71827366',
            'codigo_universitario' => '202600809',
            'nombre' => 'Rosa',
            'apellido' => 'Mamani',
            'id_carrera' => $contexto['carrera']->id_carrera,
            'correo' => 'rosa.registrada@example.test',
            'estado' => 'ACTIVO',
        ]);
        $csv = implode("\n", [
            'ci,codigo_universitario,nombre,apellido,correo,estado,carrera,asignaturas',
            '71827367,202600810,Rosa,Mamani,ROSA.REGISTRADA@example.test,ACTIVO,CDOC,MAT-AUT',
        ])."\n";

        $this->importarCsv(
            $csv,
            $contexto['asignaturaAutorizada']->id_asignatura,
            '/api/estudiantes/importar/verificar'
        )->assertOk()
            ->assertJsonPath('resumen.incorrectos', 1)
            ->assertJsonPath('resumen.importables', 0)
            ->assertJsonPath('data.0.estado', 'ERROR');

        $this->importarCsv($csv, $contexto['asignaturaAutorizada']->id_asignatura)
            ->assertOk()
            ->assertJsonPath('importados', 0)
            ->assertJsonPath('errores.0.fila', 2);

        $this->assertSame('71827366', $existente->fresh()->ci);
        $this->assertSame('202600809', $existente->fresh()->codigo_universitario);
        $this->assertSame('rosa.registrada@example.test', $existente->fresh()->correo);
        $this->assertSame(0, Usuario::where('username', '202600810')->count());
    }

    public function test_contrasta_ci_y_sis_independientemente_con_estudiantes_registrados(): void
    {
        $contexto = $this->crearContextoDocente();
        Sanctum::actingAs($contexto['docente']);
        Estudiante::create([
            'ci' => '71827369',
            'codigo_universitario' => '202600812',
            'nombre' => 'Pedro',
            'apellido' => 'Flores',
            'id_carrera' => $contexto['carrera']->id_carrera,
            'correo' => 'pedro.flores@example.test',
            'estado' => 'ACTIVO',
        ]);
        $csv = implode("\n", [
            'ci,codigo_universitario,nombre,apellido,correo,estado,carrera,asignaturas',
            '71827369,202600813,Pedro,Flores,pedro.otro@example.test,ACTIVO,CDOC,MAT-AUT',
            '71827370,202600812,Pedro,Flores,pedro.sis@example.test,ACTIVO,CDOC,MAT-AUT',
            '71827371,202600814,Pedro,Flores,pedro.flores@example.test,ACTIVO,CDOC,MAT-AUT',
        ])."\n";

        $this->importarCsv(
            $csv,
            $contexto['asignaturaAutorizada']->id_asignatura,
            '/api/estudiantes/importar/verificar'
        )->assertOk()
            ->assertJsonPath('resumen.total_registros', 3)
            ->assertJsonPath('resumen.incorrectos', 3)
            ->assertJsonPath('resumen.importables', 0)
            ->assertJsonPath('data.0.estado', 'ERROR')
            ->assertJsonPath('data.1.estado', 'ERROR')
            ->assertJsonPath('data.2.estado', 'ERROR');

        $this->assertSame(1, Estudiante::count());
        $this->assertSame(0, Usuario::whereIn('username', ['202600813', '202600814'])->count());
    }

    public function test_ya_asociado_no_crea_otra_cuenta_ni_duplica_la_materia(): void
    {
        $contexto = $this->crearContextoDocente();
        Sanctum::actingAs($contexto['docente']);
        $existente = Estudiante::create([
            'ci' => '71827368',
            'codigo_universitario' => '202600811',
            'nombre' => 'María',
            'apellido' => 'López',
            'id_carrera' => $contexto['carrera']->id_carrera,
            'correo' => 'maria.lopez@example.test',
            'estado' => 'ACTIVO',
        ]);
        DB::table('estudiante_asignatura')->insert([
            'id_estudiante' => $existente->id_estudiante,
            'id_asignatura' => $contexto['asignaturaAutorizada']->id_asignatura,
        ]);
        DB::table('padron_docente')->insert([
            'id_docente' => $contexto['docente']->id_usuario,
            'id_estudiante' => $existente->id_estudiante,
            'id_asignatura' => $contexto['asignaturaAutorizada']->id_asignatura,
        ]);
        $csv = implode("\n", [
            'ci,codigo_universitario,nombre,apellido,correo,estado,carrera,asignaturas',
            '71827368,202600811,María,López,maria.lopez@example.test,ACTIVO,CDOC,MAT-AUT',
        ])."\n";

        $this->importarCsv(
            $csv,
            $contexto['asignaturaAutorizada']->id_asignatura,
            '/api/estudiantes/importar/verificar'
        )->assertOk()
            ->assertJsonPath('resumen.existentes', 1)
            ->assertJsonPath('resumen.previamente_asociados', 1)
            ->assertJsonPath('resumen.importables', 0)
            ->assertJsonPath('data.0.estado', 'YA_ASOCIADO');

        $this->importarCsv($csv, $contexto['asignaturaAutorizada']->id_asignatura)
            ->assertOk()
            ->assertJsonPath('importados', 0)
            ->assertJsonPath('ya_asociados', 1);

        $this->assertSame(0, Usuario::where('username', '202600811')->count());
        $this->assertSame(1, DB::table('estudiante_asignatura')
            ->where('id_estudiante', $existente->id_estudiante)
            ->where('id_asignatura', $contexto['asignaturaAutorizada']->id_asignatura)
            ->count());
    }

    public function test_docente_no_puede_verificar_una_materia_que_no_tiene_asignada(): void
    {
        $contexto = $this->crearContextoDocente();
        Sanctum::actingAs($contexto['docente']);
        $csv = implode("\n", [
            'ci,codigo_universitario,nombre,apellido,correo,estado,carrera,asignaturas',
            '51728356,202600706,Elena,Choque,elena.ajena@example.test,ACTIVO,CDOC,MAT-AJENA',
        ]) . "\n";

        $this->importarCsv(
            $csv,
            $contexto['asignaturaAjena']->id_asignatura,
            '/api/estudiantes/importar/verificar'
        )->assertForbidden();

        $this->assertSame(0, Estudiante::where('codigo_universitario', '202600706')->count());
        $this->assertSame(0, Usuario::where('username', '202600706')->count());
    }

    public function test_csv_abreviado_completa_el_destino_si_la_carrera_es_unica(): void
    {
        $contexto = $this->crearContextoDocente();
        Sanctum::actingAs($contexto['docente']);
        $materia = $contexto['asignaturaAutorizada'];
        $csv = implode("\n", [
            'ci,codigo_universitario,nombre,apellido,correo,estado',
            '7826001,202601201,Ana,Prueba,abreviado@example.test,ACTIVO',
        ]);

        $this->importarCsv($csv, $materia->id_asignatura, '/api/estudiantes/importar/verificar')
            ->assertOk()
            ->assertJsonPath('resumen.importables', 1)
            ->assertJsonPath('data.0.carrera', 'CDOC')
            ->assertJsonPath('data.0.asignaturas', 'MAT-AUT');
        $this->assertDatabaseMissing('estudiante', ['codigo_universitario' => '202601201']);

        $this->importarCsv($csv, $materia->id_asignatura)->assertOk()->assertJsonPath('importados', 1);
        $estudiante = Estudiante::where('codigo_universitario', '202601201')->firstOrFail();
        $this->assertEquals($contexto['carrera']->id_carrera, $estudiante->id_carrera);
        $this->assertDatabaseHas('estudiante_asignatura', [
            'id_estudiante' => $estudiante->id_estudiante,
            'id_asignatura' => $materia->id_asignatura,
        ]);

        $otraCarrera = Carrera::create([
            'id_facultad' => $contexto['carrera']->id_facultad,
            'codigo' => 'CDOC2',
            'nombre' => 'Otra carrera',
        ]);
        $materia->carreras()->attach($otraCarrera->id_carrera);
        DB::table('docente_asignatura')->insert([
            'id_usuario' => $contexto['docente']->id_usuario,
            'id_carrera' => $otraCarrera->id_carrera,
            'id_asignatura' => $materia->id_asignatura,
        ]);

        $this->importarCsv($csv, $materia->id_asignatura, '/api/estudiantes/importar/verificar')
            ->assertUnprocessable()
            ->assertJsonPath('message', 'No se puede determinar una única carrera para la materia seleccionada. Incluye el código de carrera en el CSV.');

        $csvSinCarrera = str_replace('7826001,202601201,Ana,Prueba,abreviado@example.test',
            '7826003,202601203,Ana,Prueba,sin-carrera@example.test', $csv);
        $this->importarCsv($csvSinCarrera, $materia->id_asignatura, '/api/estudiantes/importar/verificar', $otraCarrera->id_carrera)
            ->assertOk()->assertJsonPath('data.0.carrera', 'CDOC2');
        $this->importarCsv($csvSinCarrera, $materia->id_asignatura, '/api/estudiantes/importar', $otraCarrera->id_carrera)
            ->assertOk()->assertJsonPath('importados', 1);
        $this->assertDatabaseHas('estudiante', [
            'codigo_universitario' => '202601203', 'id_carrera' => $otraCarrera->id_carrera,
        ]);

        $csvConCarrera = implode("\n", [
            'ci,codigo_universitario,nombre,apellido,correo,estado,carrera',
            '7826002,202601202,Luis,Prueba,con-carrera@example.test,ACTIVO,CDOC2',
        ]);
        $this->importarCsv($csvConCarrera, $materia->id_asignatura, '/api/estudiantes/importar/verificar')
            ->assertOk()->assertJsonPath('data.0.asignaturas', 'MAT-AUT');
        $this->importarCsv($csvConCarrera, $materia->id_asignatura)
            ->assertOk()->assertJsonPath('importados', 1);
        $this->assertDatabaseHas('estudiante_asignatura', [
            'id_estudiante' => Estudiante::where('codigo_universitario', '202601202')->firstOrFail()->id_estudiante,
            'id_asignatura' => $materia->id_asignatura,
        ]);
    }

    public function test_docentes_de_la_misma_materia_tienen_padrones_independientes(): void
    {
        $contexto = $this->crearContextoDocente();
        $docente = $contexto['docente'];
        $otro = $docente->replicate()->fill([
            'username' => 'otro_padron',
            'correo' => 'otro.padron@example.test',
        ]);
        $otro->save();
        $materia = $contexto['asignaturaAutorizada']->id_asignatura;
        DB::table('docente_asignatura')->insert([
            'id_usuario' => $otro->id_usuario,
            'id_carrera' => $contexto['carrera']->id_carrera,
            'id_asignatura' => $materia,
        ]);
        $csv = "ci,codigo_universitario,nombre,apellido,correo,estado\n7826004,202601204,Ana,Prueba,padron@example.test,ACTIVO";
        Sanctum::actingAs($docente);
        $this->importarCsv($csv, $materia)->assertOk()->assertJsonPath('importados', 1);
        $id = Estudiante::where('codigo_universitario', '202601204')->firstOrFail()->id_estudiante;
        $this->getJson("/api/estudiantes?id_asignatura={$materia}")->assertOk()->assertJsonPath('total', 1);

        Sanctum::actingAs($otro);
        $this->getJson("/api/estudiantes?id_asignatura={$materia}")->assertOk()->assertJsonPath('total', 0);
        $this->getJson("/api/estudiantes/{$id}")->assertNotFound();
        $this->importarCsv($csv, $materia)->assertOk()->assertJsonPath('importados', 1);
        $this->getJson("/api/estudiantes?id_asignatura={$materia}")->assertOk()->assertJsonPath('total', 1);
        $this->assertSame(1, Estudiante::where('codigo_universitario', '202601204')->count());
    }

    private function crearContextoDocente(): array
    {
        $rol = Rol::create(['nombre' => 'DOCENTE', 'descripcion' => 'Docente']);
        $docente = Usuario::create([
            'nombre' => 'Docente',
            'apellido' => 'Importador',
            'correo' => 'docente.importador@example.test',
            'username' => 'docente_importador',
            'password_hash' => PasswordHasher::hash('Clave123!'),
            'id_rol' => $rol->id_rol,
            'estado' => 'ACTIVO',
        ]);
        $facultad = Facultad::create(['codigo' => 'FDOC', 'nombre' => 'Facultad Docente']);
        $carrera = Carrera::create([
            'id_facultad' => $facultad->id_facultad,
            'codigo' => 'CDOC',
            'nombre' => 'Carrera Docente',
        ]);
        $autorizada = Asignatura::create(['codigo' => 'MAT-AUT', 'nombre' => 'Materia autorizada']);
        $ajena = Asignatura::create(['codigo' => 'MAT-AJENA', 'nombre' => 'Materia ajena']);
        $autorizada->carreras()->attach($carrera->id_carrera);
        $ajena->carreras()->attach($carrera->id_carrera);

        DB::table('docente_asignatura')->insert([
            'id_usuario' => $docente->id_usuario,
            'id_carrera' => $carrera->id_carrera,
            'id_asignatura' => $autorizada->id_asignatura,
        ]);

        return [
            'docente' => $docente,
            'carrera' => $carrera,
            'asignaturaAutorizada' => $autorizada,
            'asignaturaAjena' => $ajena,
        ];
    }

    private function importarCsv(string $contenido, int $idAsignatura, string $rutaApi = '/api/estudiantes/importar', ?int $idCarrera = null)
    {
        $ruta = tempnam(sys_get_temp_dir(), 'csv_docente_');
        file_put_contents($ruta, $contenido);

        try {
            return $this->postJson($rutaApi, [
                'archivo' => new UploadedFile($ruta, 'estudiantes.csv', 'text/csv', null, true),
                'id_asignatura' => $idAsignatura,
                'id_carrera' => $idCarrera,
            ]);
        } finally {
            if (file_exists($ruta)) {
                unlink($ruta);
            }
        }
    }
}
