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
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\Support\SQLiteSeguroTestCase;

class ImportarEstudiantesDocenteTest extends SQLiteSeguroTestCase
{
    public function test_docente_importa_materia_autorizada_y_reimporta_sin_duplicar(): void
    {
        Mail::fake();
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
            'errores' => [],
        ]);

        $segunda = $this->importarCsv($csv, $contexto['asignaturaAutorizada']->id_asignatura);
        $segunda->assertOk()->assertJson([
            'importados' => 1,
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
        Mail::fake();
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
            ->assertJsonPath('resumen.nuevos', 1)
            ->assertJsonPath('resumen.existentes', 1)
            ->assertJsonPath('resumen.duplicados', 1)
            ->assertJsonPath('resumen.con_errores', 2)
            ->assertJsonPath('resumen.importables', 2)
            ->assertJsonPath('data.0.estado', 'NUEVO')
            ->assertJsonPath('data.1.estado', 'DUPLICADO')
            ->assertJsonPath('data.2.estado', 'EXISTENTE')
            ->assertJsonPath('data.3.estado', 'ERROR');

        $this->assertSame(0, Estudiante::where('codigo_universitario', '202600703')->count());
        $this->assertSame(1, Estudiante::where('id_estudiante', $existente->id_estudiante)->count());
        $this->assertSame(0, Usuario::whereIn('username', ['202600703', '202600704'])->count());
        $this->assertSame(0, DB::table('estudiante_asignatura')->where('id_estudiante', $existente->id_estudiante)->count());
        Mail::assertNothingSent();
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

    private function importarCsv(string $contenido, int $idAsignatura, string $rutaApi = '/api/estudiantes/importar')
    {
        $ruta = tempnam(sys_get_temp_dir(), 'csv_docente_');
        file_put_contents($ruta, $contenido);

        try {
            return $this->postJson($rutaApi, [
                'archivo' => new UploadedFile($ruta, 'estudiantes.csv', 'text/csv', null, true),
                'id_asignatura' => $idAsignatura,
            ]);
        } finally {
            if (file_exists($ruta)) {
                unlink($ruta);
            }
        }
    }
}
