<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Usuario;
use App\Services\AsignacionMateriasDocenteService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;


class DocenteAsignaturaController extends Controller
{

public function misMaterias(Request $request)
{
    $usuario = $request->user();

    if (strtoupper($usuario->rol?->nombre ?? '') !== 'DOCENTE') {
        return response()->json([
            'message' => 'Solo los docentes pueden consultar sus materias.',
        ], 403);
    }

    $materias = DB::table('docente_asignatura as da')
        ->join(
            'asignatura as a',
            'a.id_asignatura',
            '=',
            'da.id_asignatura'
        )
        ->where('da.id_usuario', $usuario->id_usuario)
        ->select(
            'a.id_asignatura',
            'a.codigo',
            'a.nombre',
            'a.nombre as asignatura'
        )
        ->distinct()
        ->orderBy('a.nombre')
        ->orderBy('a.id_asignatura')
        ->get();

    $carreras = DB::table('docente_asignatura as da')
        ->join('carrera as c', 'c.id_carrera', '=', 'da.id_carrera')
        ->where('da.id_usuario', $usuario->id_usuario)
        ->orderBy('c.nombre')->orderBy('c.id_carrera')
        ->get(['da.id_asignatura', 'c.id_carrera', 'c.codigo', 'c.nombre'])
        ->groupBy('id_asignatura');

    foreach ($materias as $materia) {
        $materia->carreras = $carreras->get($materia->id_asignatura, collect())
            ->map(fn ($carrera) => [
                'id_carrera' => $carrera->id_carrera,
                'codigo' => $carrera->codigo,
                'nombre' => $carrera->nombre,
            ])->values();
    }

    return response()->json(['materias' => $materias]);
}

    private function verificarDocente(Usuario $usuario): void
    {
        $usuario->loadMissing('rol');

        if (strtoupper($usuario->rol?->nombre ?? '') !== 'DOCENTE') {
            throw ValidationException::withMessages([
                'docente' => 'El usuario seleccionado no tiene el rol DOCENTE.',
            ]);
        }
    }

    public function index(Usuario $usuario)
    {
        $this->verificarDocente($usuario);

        $materias = DB::table('docente_asignatura as da')
            ->join('asignatura as a', 'a.id_asignatura', '=', 'da.id_asignatura')
            ->join('carrera as c', 'c.id_carrera', '=', 'da.id_carrera')
            ->where('da.id_usuario', $usuario->id_usuario)
            ->select(
                'da.id_carrera',
                'c.nombre as carrera',
                'da.id_asignatura',
                'a.codigo',
                'a.nombre as asignatura',
                'da.fecha_asignacion'
            )
            ->orderBy('c.nombre')
            ->orderBy('a.nombre')
            ->get();

        return response()->json([
            'docente' => $usuario->only('id_usuario', 'nombre', 'apellido'),
            'materias' => $materias,
        ]);
    }

    public function update(Request $request, Usuario $usuario, AsignacionMateriasDocenteService $asignaciones)
    {
        $this->verificarDocente($usuario);

        $datos = $request->validate([
            'materias' => ['required', 'array'],
            ...AsignacionMateriasDocenteService::REGLAS_DE_PARES,
        ]);

        $total = $asignaciones->reemplazar($usuario, $datos['materias']);

        return response()->json([
            'message' => 'Materias del docente actualizadas correctamente.',
            'total' => $total,
        ]);
    }
}
