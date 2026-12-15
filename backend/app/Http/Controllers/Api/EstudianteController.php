<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Asignatura;
use App\Models\Carrera;
use App\Models\Estudiante;
use App\Services\QrTokenService;
use App\Services\CuentaEstudianteService;
use App\Services\ImportadorEstudiantesCsvService;
use App\Services\HistorialDisciplinarioService;
use App\Services\ControladorAccesoService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class EstudianteController extends Controller
{


private function esAdministrador(Request $request): bool
{
    return strtoupper($request->user()->rol?->nombre ?? '') === 'ADMINISTRADOR';
}

    public function index(Request $request, ControladorAccesoService $controladorAcceso)
{
    $usuario = $request->user();
    $rol = strtoupper($usuario->rol?->nombre ?? '');

    if (!in_array($rol, ['ADMINISTRADOR', 'DOCENTE', 'CONTROL_INGRESO'], true)) {
        return response()->json([
            'message' => 'No tienes permiso para consultar estudiantes.',
        ], 403);
    }

    $query = Estudiante::with([
        'carrera',
        'asignaturas',
        'foto:id_foto,id_estudiante,estado_validacion',
    ]);

    if ($rol === 'ADMINISTRADOR') {
        $query->with('usuario:id_usuario,nombre,apellido,correo,username');
    }

    if ($rol === 'DOCENTE') {
        $query->whereExists(function ($subquery) use ($usuario) {
            $subquery->selectRaw('1')
                ->from('estudiante_asignatura as ea')
                ->join('docente_asignatura as da', function ($join) {
                    $join->on(
                        'da.id_asignatura',
                        '=',
                        'ea.id_asignatura'
                    )->on(
                        'da.id_carrera',
                        '=',
                        'estudiante.id_carrera'
                    );
                })
                ->whereColumn(
                    'ea.id_estudiante',
                    'estudiante.id_estudiante'
                )
                ->where('da.id_usuario', $usuario->id_usuario);
        });
    }

    if ($rol === 'CONTROL_INGRESO') {
        abort_unless($request->filled('id_examen'), 403);
        $filtro = $request->validate(['id_examen' => ['required', 'integer', 'exists:examen,id_examen']]);
        $idExamen = (int) $filtro['id_examen'];
        abort_unless($controladorAcceso->puedeAccederExamen((int) $usuario->id_usuario, $idExamen), 403);
        $asignaciones = $controladorAcceso->asignacionesAmbiente((int) $usuario->id_usuario, $idExamen);
        $query->whereHas('habilitaciones', fn ($habilitaciones) => $habilitaciones
            ->where('id_examen', $idExamen)
            ->where(fn ($aulas) => $aulas->whereNull('id_asignacion_ambiente')
                ->orWhereIn('id_asignacion_ambiente', $asignaciones)));
    }


    $idAsignatura = null;
    // Filtrar estudiantes por una materia específica.
    if ($request->filled('id_asignatura')) {
        $datosFiltro = $request->validate([
            'id_asignatura' => [
                'required',
                'integer',
                'exists:asignatura,id_asignatura',
            ],
        ]);

        $idAsignatura = (int) $datosFiltro['id_asignatura'];

        $query->whereHas('asignaturas', function ($q) use ($idAsignatura) {
            $q->where('asignatura.id_asignatura', $idAsignatura);
        });

        // Para docentes, comprobar también la carrera
        // y que tengan asignada esta materia.
        if ($rol === 'DOCENTE') {
            $query->whereExists(function ($subquery) use ($usuario, $idAsignatura) {
                $subquery->selectRaw('1')
                    ->from('docente_asignatura as da')
                    ->whereColumn(
                        'da.id_carrera',
                        'estudiante.id_carrera'
                    )
                    ->where('da.id_usuario', $usuario->id_usuario)
                    ->where('da.id_asignatura', $idAsignatura);
            });
        }
    }

    if ($request->filled('id_facultad')) {
        $filtro = $request->validate([
            'id_facultad' => ['required', 'integer', 'exists:facultad,id_facultad'],
        ]);
        $query->whereHas('carrera', fn ($carrera) => $carrera->where('id_facultad', $filtro['id_facultad']));
    }

    if ($request->filled('id_carrera')) {
        $filtro = $request->validate([
            'id_carrera' => ['required', 'integer', 'exists:carrera,id_carrera'],
        ]);
        $query->where('estudiante.id_carrera', $filtro['id_carrera']);
    }

    if ($request->filled('estado')) {
        $query->where('estado', $request->estado);
    }

    if ($request->filled('buscar')) {
        $buscar = $request->buscar;

        $operador = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
        $query->where(function ($q) use ($buscar, $operador) {
            $q->where('nombre', $operador, "%{$buscar}%")
                ->orWhere('apellido', $operador, "%{$buscar}%")
                ->orWhere('ci', $operador, "%{$buscar}%")
                ->orWhere('codigo_universitario', $operador, "%{$buscar}%")
                ->orWhere('correo', $operador, "%{$buscar}%");
        });
    }


$estudiantes = $query->orderBy('apellido')->paginate(20);

if ($rol === 'DOCENTE') {
    $asignaciones = DB::table('docente_asignatura')
        ->where('id_usuario', $usuario->id_usuario)
        ->when($idAsignatura !== null, fn ($query) => $query->where('id_asignatura', $idAsignatura))
        ->get(['id_carrera', 'id_asignatura']);

    $materiasPorCarrera = $asignaciones
        ->groupBy('id_carrera')
        ->map(fn ($filas) => $filas->pluck('id_asignatura')->all());

    $estudiantes->getCollection()->each(
        function ($estudiante) use ($materiasPorCarrera) {
            $idsPermitidos = $materiasPorCarrera
                ->get($estudiante->id_carrera, []);

            $estudiante->setRelation(
                'asignaturas',
                $estudiante->asignaturas
                    ->whereIn('id_asignatura', $idsPermitidos)
                    ->values()
            );
        }
    );
}

return response()->json($estudiantes);

}


    public function store(Request $request)
    {

if (!$this->esAdministrador($request)) {
    return response()->json([
        'message' => 'Solo el administrador puede modificar estudiantes.'
    ], 403);
}

        $data = $request->validate([
            'ci'                   => 'required|string|max:20|unique:estudiante,ci',
            'nombre'               => 'required|string|max:100',
            'apellido'             => 'required|string|max:100',
            'codigo_universitario' => 'required|string|max:50|unique:estudiante,codigo_universitario',
            'id_carrera'           => 'required|integer|exists:carrera,id_carrera',
            'asignaturas'          => 'nullable|array',
            'asignaturas.*'        => 'integer|distinct|exists:asignatura,id_asignatura',
            'correo'               => 'required|email|max:150',
            'estado'               => [
                'required',
                \Illuminate\Validation\Rule::in([
                    'ACTIVO',
                    'INACTIVO',
                ]),
            ],
        ]);

$asignaturas = $data['asignaturas'] ?? [];
unset($data['asignaturas']);

$cantidadAsignaturasValidas = Asignatura::whereIn(
    'id_asignatura',
    $asignaturas
)
    ->whereHas('carreras', function ($query) use ($data) {
        $query->where('carrera.id_carrera', $data['id_carrera']);
    })
    ->count();

if ($cantidadAsignaturasValidas !== count($asignaturas)) {
    return response()->json([
        'message' => 'Una o más asignaturas no pertenecen a la carrera seleccionada.',
        'errors' => [
            'asignaturas' => [
                'Todas las asignaturas deben pertenecer a la carrera seleccionada.',
            ],
        ],
    ], 422);
}


$usuarioNuevo = null;

try {
    DB::transaction(function () use (
        $data,
        $asignaturas,
        &$estudiante,
        &$usuarioNuevo
    ) {
        $estudiante = Estudiante::create($data);

        $estudiante->asignaturas()->sync($asignaturas);

        $usuarioNuevo = app(CuentaEstudianteService::class)
            ->crearCuenta($estudiante);
    });
} catch (\Throwable $e) {
    report($e);

    return response()->json([
        'message' => 'No se pudo completar el registro del estudiante.',
    ], 422);
}

$estudiante->refresh()->load([
    'carrera',
    'asignaturas',
]);

return response()->json([
    'estudiante' => $estudiante,
    'cuenta_creada' => $usuarioNuevo !== null,
], 201);

    }

    public function verificarImportacion(Request $request, ImportadorEstudiantesCsvService $importador)
    {
        $usuario = $request->user();
        $rol = strtoupper($usuario->rol?->nombre ?? '');

        if (!in_array($rol, ['ADMINISTRADOR', 'DOCENTE'], true)) {
            return response()->json(['message' => 'No tienes permiso para importar estudiantes.'], 403);
        }

        $datos = $request->validate([
            'archivo' => ['required', 'file', 'mimes:csv,txt', 'max:2048'],
            'id_asignatura' => [
                Rule::requiredIf(fn () => $rol === 'DOCENTE'),
                'nullable',
                'integer',
                'exists:asignatura,id_asignatura',
            ],
        ]);

        $resultado = $importador->verificar(
            $datos['archivo'],
            $usuario,
            isset($datos['id_asignatura']) ? (int) $datos['id_asignatura'] : null
        );

        if (isset($resultado['error'])) {
            return response()->json($resultado['body'], $resultado['status']);
        }

        return response()->json($resultado);
    }

    public function importar(Request $request, ImportadorEstudiantesCsvService $importador)
    {
        $usuario = $request->user();
        $rol = strtoupper($usuario->rol?->nombre ?? '');

        if (!in_array($rol, ['ADMINISTRADOR', 'DOCENTE'], true)) {
            return response()->json(['message' => 'No tienes permiso para importar estudiantes.'], 403);
        }

        $datos = $request->validate([
            'archivo' => ['required', 'file', 'mimes:csv,txt', 'max:2048'],
            'id_asignatura' => [
                Rule::requiredIf(fn () => $rol === 'DOCENTE'),
                'nullable',
                'integer',
                'exists:asignatura,id_asignatura',
            ],
        ]);

        $resultado = $importador->importar(
            $datos['archivo'],
            $usuario,
            isset($datos['id_asignatura']) ? (int) $datos['id_asignatura'] : null
        );

        if (isset($resultado['error'])) {
            return response()->json($resultado['body'], $resultado['status']);
        }

        return response()->json($resultado);
    }


public function show(Request $request, string $id)
{
    $usuario = $request->user();
    $rol = strtoupper($usuario->rol?->nombre ?? '');

    if (!in_array($rol, ['ADMINISTRADOR', 'DOCENTE'], true)) {
        return response()->json([
            'message' => 'No tienes permiso para consultar estudiantes.',
        ], 403);
    }

    $query = Estudiante::query();

    if ($rol === 'DOCENTE') {
        $query->whereExists(function ($subquery) use ($usuario) {
            $subquery->selectRaw('1')
                ->from('estudiante_asignatura as ea')
                ->join('docente_asignatura as da', function ($join) {
                    $join->on(
                        'da.id_asignatura',
                        '=',
                        'ea.id_asignatura'
                    )->on(
                        'da.id_carrera',
                        '=',
                        'estudiante.id_carrera'
                    );
                })
                ->whereColumn(
                    'ea.id_estudiante',
                    'estudiante.id_estudiante'
                )
                ->where('da.id_usuario', $usuario->id_usuario);
        });
    }



$relaciones = [
    'carrera',
    'asignaturas',
];

if ($rol === 'DOCENTE') {
    $relaciones['habilitaciones'] = function ($queryHabilitaciones) use ($usuario) {
        $queryHabilitaciones->whereHas(
            'examen',
            function ($queryExamenes) use ($usuario) {
                $queryExamenes->whereExists(
                    function ($subquery) use ($usuario) {
                        $subquery->selectRaw('1')
                            ->from('docente_asignatura as da')
                            ->join('estudiante as e', function ($join) {
                                $join->on(
                                    'e.id_carrera',
                                    '=',
                                    'da.id_carrera'
                                );
                            })
                            ->whereColumn(
                                'e.id_estudiante',
                                'habilitacion.id_estudiante'
                            )
                            ->whereColumn(
                                'da.id_asignatura',
                                'examen.id_asignatura'
                            )
                            ->whereColumn('da.id_usuario', 'examen.id_docente')
                            ->where(
                                'da.id_usuario',
                                $usuario->id_usuario
                            );
                    }
                );
            }
        )->with('examen');
    };
} else {
    $relaciones[] = 'habilitaciones.examen';
}

$estudiante = $query->with($relaciones)->findOrFail($id);


if ($rol === 'DOCENTE') {
    $idsPermitidos = DB::table('docente_asignatura')
        ->where('id_usuario', $usuario->id_usuario)
        ->where('id_carrera', $estudiante->id_carrera)
        ->pluck('id_asignatura')
        ->all();

    $estudiante->setRelation(
        'asignaturas',
        $estudiante->asignaturas
            ->whereIn('id_asignatura', $idsPermitidos)
            ->values()
    );
}

return response()->json($estudiante);

}


    public function update(Request $request, string $id)
    {

if (!$this->esAdministrador($request)) {
    return response()->json([
        'message' => 'Solo el administrador puede modificar estudiantes.'
    ], 403);
}

        $estudiante = Estudiante::findOrFail($id);

        if ($request->has('estado') && is_string($request->input('estado'))) {
    $request->merge([
        'estado' => strtoupper(trim($request->input('estado'))),
    ]);
}

        $data = $request->validate([
            'ci'                   => "sometimes|required|string|max:20|unique:estudiante,ci,{$id},id_estudiante",
            'nombre'               => 'sometimes|required|string|max:100',
            'apellido'             => 'sometimes|required|string|max:100',
            'codigo_universitario' => "sometimes|required|string|max:50|unique:estudiante,codigo_universitario,{$id},id_estudiante",
            'id_carrera'           => 'sometimes|required|integer|exists:carrera,id_carrera',
            'asignaturas'          => 'sometimes|nullable|array',
            'asignaturas.*'        => 'integer|distinct|exists:asignatura,id_asignatura',
            'correo'               => 'sometimes|required|email|max:150',
            'estado'               => 'sometimes|required|in:ACTIVO,INACTIVO',
        ]);

$asignaturas = array_key_exists('asignaturas', $data)
    ? ($data['asignaturas'] ?? [])
    : null;
unset($data['asignaturas']);

$idCarrera = $data['id_carrera'] ?? $estudiante->id_carrera;

if ($asignaturas === null && isset($data['id_carrera'])) {
    $asignaturas = $estudiante->asignaturas()
        ->pluck('asignatura.id_asignatura')
        ->all();
}

if ($asignaturas !== null) {
    $cantidadAsignaturasValidas = Asignatura::whereIn(
        'id_asignatura',
        $asignaturas
    )
        ->whereHas('carreras', function ($query) use ($idCarrera) {
            $query->where('carrera.id_carrera', $idCarrera);
        })
        ->count();

    if ($cantidadAsignaturasValidas !== count($asignaturas)) {
        return response()->json([
            'message' => 'Una o más asignaturas no pertenecen a la carrera seleccionada.',
            'errors' => [
                'asignaturas' => [
                    'Todas las asignaturas deben pertenecer a la carrera seleccionada.',
                ],
            ],
        ], 422);
    }
}

try {
    DB::transaction(function () use ($estudiante, $data, $asignaturas) {
        $estudiante->update($data);

        if ($asignaturas !== null) {
            $estudiante->asignaturas()->sync($asignaturas);
        }

        app(CuentaEstudianteService::class)->sincronizarCuenta($estudiante->fresh());
    });
} catch (\Throwable $e) {
    report($e);
    return response()->json([
        'message' => 'No se pudieron actualizar el estudiante y sus credenciales.',
    ], 422);
}

    $estudiante->load([
        'carrera',
        'asignaturas',
    ]);

        return response()->json($estudiante);
    }

public function destroy(Request $request, string $id)
{
    if (!$this->esAdministrador($request)) {
        return response()->json([
            'message' => 'Solo el administrador puede eliminar estudiantes.'
        ], 403);
    }

    DB::transaction(function () use ($id) {
        $estudiante = Estudiante::query()->lockForUpdate()->findOrFail($id);
        abort_if(
            HistorialDisciplinarioService::tieneAntecedentes((int) $estudiante->getKey()),
            409,
            'El estudiante tiene antecedentes disciplinarios y su ficha no se puede eliminar desde la aplicación.'
        );

        $cuenta = $estudiante->usuario()
            ->whereHas('rol', fn ($rol) => $rol->where('nombre', 'ESTUDIANTE'))
            ->lockForUpdate()
            ->first();

        $estudiante->delete();

        if ($cuenta) {
            $cuenta->tokens()->delete();
            if (Schema::hasTable('sessions')) {
                DB::table('sessions')->where('user_id', $cuenta->getKey())->delete();
            }
            $cuenta->delete();
        }
    });

    return response()->json([
        'message' => 'Estudiante eliminado.'
    ]);
}

    /**
     * Generar código QR para un estudiante (S3-VER01-01).
     */
    public function generarQr(Request $request, string|int $id, QrTokenService $qrService)
    {
        $estudiante = Estudiante::find($id);

        if (!$estudiante) {
            return response()->json([
                'message' => 'Estudiante no encontrado.',
            ], 404);
        }

        if (!$estudiante->tieneFotoValida()) {
            return response()->json([
                'code' => 'FOTO_OBLIGATORIA',
                'message' => 'El estudiante debe registrar una fotografía válida antes de generar su código QR.',
            ], 409);
        }

        $svg = $qrService->generarSvg($estudiante);

        return response($svg, 200, [
            'Content-Type' => 'image/svg+xml',
            'Content-Disposition' => sprintf('inline; filename="qr-estudiante-%s.svg"', $estudiante->id_estudiante),
        ]);
    }

}
