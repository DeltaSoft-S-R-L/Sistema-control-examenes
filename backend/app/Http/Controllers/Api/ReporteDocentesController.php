<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReporteDocentesController extends Controller
{
    public function index(Request $request)
    {
        $filtros = $request->validate([
            'id_facultad' => ['sometimes', 'nullable', 'integer', 'exists:facultad,id_facultad'],
            'id_carrera' => ['sometimes', 'nullable', 'integer', 'exists:carrera,id_carrera'],
            'id_asignatura' => ['sometimes', 'nullable', 'integer', 'exists:asignatura,id_asignatura'],
            'buscar' => ['sometimes', 'nullable', 'string', 'max:120'],
        ]);

        $consulta = DB::table('usuario as u')
            ->join('rol as r', 'r.id_rol', '=', 'u.id_rol')
            ->leftJoin('docente_asignatura as da', 'da.id_usuario', '=', 'u.id_usuario')
            ->leftJoin('carrera as c', 'c.id_carrera', '=', 'da.id_carrera')
            ->leftJoin('asignatura as a', 'a.id_asignatura', '=', 'da.id_asignatura')
            ->where('r.nombre', 'DOCENTE')
            ->whereNull('u.deleted_at');

        if (!empty($filtros['id_facultad'])) {
            $consulta->where('c.id_facultad', $filtros['id_facultad']);
        }
        if (!empty($filtros['id_carrera'])) {
            $consulta->where('da.id_carrera', $filtros['id_carrera']);
        }
        if (!empty($filtros['id_asignatura'])) {
            $consulta->where('da.id_asignatura', $filtros['id_asignatura']);
        }

        $buscar = trim((string) ($filtros['buscar'] ?? ''));
        if ($buscar !== '') {
            $operador = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $consulta->where(function ($query) use ($buscar, $operador) {
                $query->where('u.nombre', $operador, '%'.$buscar.'%')
                    ->orWhere('u.apellido', $operador, '%'.$buscar.'%');
            });
        }

        $asignaciones = $consulta
            ->orderBy('u.apellido')
            ->orderBy('u.nombre')
            ->orderBy('c.nombre')
            ->orderBy('a.codigo')
            ->get([
                'u.id_usuario',
                'u.nombre',
                'u.apellido',
                'u.correo',
                'u.estado',
                'c.id_carrera',
                'c.nombre as carrera',
                'a.id_asignatura',
                'a.codigo as codigo_asignatura',
                'a.nombre as nombre_asignatura',
            ]);

        // Una fila representa una combinación docente-carrera. Las materias
        // asociadas se agrupan para evitar duplicar al docente por asignación.
        $datos = $asignaciones
            ->groupBy(fn ($fila) => $fila->id_usuario.':'.$fila->id_carrera)
            ->map(function ($materias) {
                $primera = $materias->first();

                return [
                    'id_usuario' => $primera->id_usuario,
                    'nombre_completo' => trim($primera->nombre.' '.$primera->apellido),
                    'carrera' => $primera->carrera,
                    'asignaturas' => $materias
                        ->whereNotNull('id_asignatura')
                        ->map(fn ($materia) => trim($materia->codigo_asignatura.' - '.$materia->nombre_asignatura))
                        ->unique()
                        ->sort()
                        ->values(),
                    'correo' => $primera->correo,
                    'estado' => $primera->estado,
                ];
            })
            ->values();

        return response()->json([
            'data' => $datos,
            'resumen' => ['total_registros' => $datos->count()],
        ]);
    }
}
