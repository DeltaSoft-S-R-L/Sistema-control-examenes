<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Examen;
use App\Services\ControladorAccesoService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ReporteController extends Controller
{
    /**
     * Reportes combinables por examen, fecha, estudiante y tipo de evento.
     * Los registros se leen de las tablas persistentes de ingresos e incidencias.
     */
    public function general(Request $request)
    {
        $filters = $request->validate([
            'categoria' => ['required', 'in:examenes,asistencia,ingresos,incidencias,excepciones'],
            'id_examen' => ['nullable', 'integer', 'exists:examen,id_examen'],
            'id_estudiante' => ['nullable', 'integer', 'exists:estudiante,id_estudiante'],
            'buscar_estudiante' => ['nullable', 'string', 'max:120'],
            'fecha_desde' => ['nullable', 'date'],
            'fecha_hasta' => ['nullable', 'date', 'after_or_equal:fecha_desde'],
            'tipo' => ['nullable', 'string', 'max:50'],
            'tipo_ingreso' => ['nullable', 'in:EN_SALA,PRESENTE,EXPULSADO,AUSENTE,RECHAZADO'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:500'],
        ]);

        $categoria = $filters['categoria'];
        $perPage = (int) ($filters['per_page'] ?? 100);
        $usuario = $request->user();
        if ($usuario?->rolCanonico() === 'DOCENTE') {
            $filters += $request->validate(['id_asignatura' => ['nullable', 'integer', 'min:1']]);
        }
        $idControlador = $usuario?->rolCanonico() === 'CONTROL_INGRESO' ? (int) $usuario->id_usuario : null;
        $acceso = app(ControladorAccesoService::class);
        $idExamen = $filters['id_examen'] ?? null;
        if ($idControlador !== null && $idExamen !== null && !$acceso->puedeAccederExamen($idControlador, (int) $idExamen)) {
            return response()->json(['message' => 'No tiene permisos para consultar este examen.'], 403);
        }
        $asignacionesControl = $idControlador !== null
            ? $acceso->asignacionesDelRegistro($idControlador, 'examen')
            : null;

        if ($categoria === 'examenes') {
            $query = Examen::withTrashed()
                ->with('asignatura')
                ->select(['id_examen', 'id_asignatura', 'nombre', 'fecha', 'hora_inicio', 'estado'])
                ->withCount([
                    'habilitaciones as habilitados' => function ($q) use ($filters, $asignacionesControl) {
                        if ($asignacionesControl !== null) {
                            $q->whereIn('id_asignacion_ambiente', $asignacionesControl);
                        }
                        $this->filtrarEstudiantesRelacionados($q, $filters);
                    },
                    'incidencias as incidencias' => function ($q) use ($filters, $asignacionesControl) {
                        if ($asignacionesControl !== null) {
                            $q->whereIn('id_asignacion_ambiente', $asignacionesControl);
                        }
                        if (!empty($filters['tipo'])) $q->where('tipo', $filters['tipo']);
                    },
                    'incidencias as excepciones' => function ($q) use ($asignacionesControl) {
                        $q->where('tipo', 'INGRESO_CONDICIONAL');
                        if ($asignacionesControl !== null) {
                            $q->whereIn('id_asignacion_ambiente', $asignacionesControl);
                        }
                    },
                ]);

            $this->filtrarExamenes($query, $filters, $usuario, $asignacionesControl);
            $paginator = $query->orderByDesc('fecha')->orderBy('hora_inicio')->paginate($perPage);
        } elseif ($categoria === 'asistencia') {
            $query = DB::table('habilitacion as h')
                ->join('estudiante as est', 'est.id_estudiante', '=', 'h.id_estudiante')
                ->join('examen as ex', 'ex.id_examen', '=', 'h.id_examen')
                ->leftJoin('ingreso as i', 'i.id_habilitacion', '=', 'h.id_habilitacion')
                ->leftJoin('asignacion_ambiente as aa', fn ($join) => $join->on('aa.id_asignacion_ambiente', '=', DB::raw('COALESCE(h.id_asignacion_ambiente, i.id_asignacion_ambiente)')))
                ->leftJoin('ambiente as a', 'a.id_ambiente', '=', 'aa.id_ambiente')
                ->leftJoin('expulsion as exp', 'exp.id_ingreso', '=', 'i.id_ingreso');

            $this->filtrarEventos($query, $filters, $usuario, 'ex', 'est', 'ex.fecha', 'COALESCE(h.id_asignacion_ambiente, i.id_asignacion_ambiente)');
            if (!empty($filters['tipo_ingreso'])) {
                $this->filtrarTipoAsistencia($query, $filters['tipo_ingreso']);
            }

            $query->select([
                'h.id_habilitacion', 'ex.id_examen', 'ex.nombre as examen', 'ex.fecha as fecha_examen',
                'est.id_estudiante', 'est.nombre', 'est.apellido', 'est.ci', 'est.codigo_universitario',
                'i.id_ingreso', 'i.fecha_hora as fecha_hora_ingreso', 'a.nombre as ambiente',
                DB::raw("CASE WHEN exp.id_expulsion IS NOT NULL THEN 'EXPULSADO' WHEN i.id_ingreso IS NOT NULL THEN 'PRESENTE' ELSE 'AUSENTE' END as asistencia"),
            ]);
            $paginator = $query->orderByDesc('ex.fecha')->orderBy('est.apellido')->orderBy('est.nombre')->paginate($perPage);
        } elseif ($categoria === 'ingresos') {
            $ingresos = $this->consultaIngresosConfirmados($filters, $usuario);
            $rechazos = $this->consultaIntentosRechazados($filters, $usuario);
            $eventos = $ingresos->unionAll($rechazos);
            $query = DB::query()->fromSub($eventos, 'reporte_ingresos');

            if (!empty($filters['tipo_ingreso'])) {
                $query->where('tipo_ingreso', $filters['tipo_ingreso'] === 'PRESENTE' ? 'EN_SALA' : $filters['tipo_ingreso']);
            }
            $paginator = $query->orderByDesc('fecha_hora')->paginate($perPage);
        } else {
            $query = DB::table('incidencia as i')
                ->join('examen as ex', 'ex.id_examen', '=', 'i.id_examen')
                ->leftJoin('estudiante as est', 'est.id_estudiante', '=', 'i.id_estudiante')
                ->leftJoin('usuario as u', 'u.id_usuario', '=', 'i.id_usuario');

            $this->filtrarEventos($query, $filters, $usuario, 'ex', 'est', 'i.fecha_hora', 'i.id_asignacion_ambiente');
            if ($categoria === 'excepciones') {
                $query->where('i.tipo', 'INGRESO_CONDICIONAL');
            } elseif (!empty($filters['tipo'])) {
                $query->where('i.tipo', $filters['tipo']);
            }

            $query->select([
                'i.id_incidencia as id_registro', 'i.id_examen', 'ex.nombre as examen', 'ex.fecha as fecha_examen',
                'i.fecha_hora', 'i.id_estudiante', 'est.nombre as estudiante_nombre', 'est.apellido as estudiante_apellido',
                'est.ci', 'est.codigo_universitario', 'i.tipo', 'i.descripcion', 'i.autorizado_por',
                'u.id_usuario as id_operador', 'u.nombre as operador_nombre', 'u.apellido as operador_apellido',
            ]);
            $paginator = $query->orderByDesc('i.fecha_hora')->paginate($perPage);
        }

        return response()->json([
            'categoria' => $categoria,
            'resumen' => ['total_registros' => $paginator->total()],
            'data' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function examenes(Request $request)
    {
        $usuario = $request->user();
        $query = Examen::withTrashed()->with('asignatura')->orderByDesc('fecha')->orderBy('hora_inicio');

        if ($usuario?->rolCanonico() === 'DOCENTE') {
            if ($request->filled('id_asignatura')) {
                $filtro = $request->validate(['id_asignatura' => ['required', 'integer', 'min:1']]);
                $query->where('id_asignatura', $filtro['id_asignatura']);
            }
            $query->deDocente($usuario);
        } elseif ($usuario?->rolCanonico() === 'CONTROL_INGRESO') {
            $query->whereIn('id_examen', app(ControladorAccesoService::class)->examenesAsignados((int) $usuario->id_usuario));
        }

        return response()->json($query->get(['id_examen', 'id_asignatura', 'nombre', 'fecha', 'hora_inicio', 'estado']));
    }

    public function asistencia(Request $request, int $id)
    {
        $examen = $this->examenAutorizado($request, $id);
        if ($examen instanceof \Illuminate\Http\JsonResponse) return $examen;

        $asignacionAmbiente = Schema::hasColumn('habilitacion', 'id_asignacion_ambiente')
            ? DB::raw('COALESCE(h.id_asignacion_ambiente, i.id_asignacion_ambiente)')
            : DB::raw('i.id_asignacion_ambiente');

        $rows = DB::table('habilitacion as h')
            ->join('estudiante as e', 'e.id_estudiante', '=', 'h.id_estudiante')
            ->leftJoin('ingreso as i', 'i.id_habilitacion', '=', 'h.id_habilitacion')
            ->leftJoin('asignacion_ambiente as aa', fn ($join) => $join->on('aa.id_asignacion_ambiente', '=', $asignacionAmbiente))
            ->leftJoin('ambiente as a', 'a.id_ambiente', '=', 'aa.id_ambiente')
            ->leftJoin('expulsion as ex', 'ex.id_ingreso', '=', 'i.id_ingreso')
            ->where('h.id_examen', $id)
            ->orderBy('e.apellido')->orderBy('e.nombre');

        if ($request->user()?->rolCanonico() === 'DOCENTE') {
            $idsEstudiantes = DB::table('docente_asignatura as da')
                ->join('estudiante as e', 'e.id_carrera', '=', 'da.id_carrera')
                ->where('da.id_usuario', $request->user()->id_usuario)
                ->where('da.id_asignatura', $examen->id_asignatura)
                ->select('e.id_estudiante');
            $rows->whereIn('h.id_estudiante', $idsEstudiantes);
        } elseif ($request->user()?->rolCanonico() === 'CONTROL_INGRESO') {
            $rows->whereIn(
                DB::raw('COALESCE(h.id_asignacion_ambiente, i.id_asignacion_ambiente)'),
                app(ControladorAccesoService::class)->asignacionesAmbiente((int) $request->user()->id_usuario, $id)
            );
        }

        $rows = $rows->get([
                'h.id_habilitacion', 'h.estado as estado_habilitacion',
                'e.id_estudiante', 'e.nombre', 'e.apellido', 'e.ci', 'e.codigo_universitario',
                'i.id_ingreso', 'i.fecha_hora as fecha_hora_ingreso',
                'a.nombre as ambiente', 'a.codigo as codigo_ambiente',
                'ex.id_expulsion', 'ex.motivo as motivo_expulsion', 'ex.fecha_hora as fecha_hora_expulsion',
            ])->map(function ($row) {
                $row->asistencia = $row->id_ingreso ? ($row->id_expulsion ? 'EXPULSADO' : 'PRESENTE') : 'AUSENTE';
                return $row;
            });

        return response()->json([
            'examen' => ['id_examen' => $examen->id_examen, 'nombre' => $examen->nombre, 'fecha' => $examen->fecha, 'asignatura' => $examen->asignatura?->nombre],
            'resumen' => [
                'habilitados' => $rows->count(),
                'presentes' => $rows->whereIn('asistencia', ['PRESENTE', 'EXPULSADO'])->count(),
                'ausentes' => $rows->where('asistencia', 'AUSENTE')->count(),
                'expulsados' => $rows->where('asistencia', 'EXPULSADO')->count(),
            ],
            'data' => $rows->values(),
        ]);
    }

    public function intentos(Request $request, int $id)
    {
        $examen = $this->examenAutorizado($request, $id);
        if ($examen instanceof \Illuminate\Http\JsonResponse) return $examen;

        $intentos = DB::table('intento_ingreso as ii')
            ->leftJoin('estudiante as e', 'e.id_estudiante', '=', 'ii.id_estudiante')
            ->leftJoin('usuario as u', 'u.id_usuario', '=', 'ii.id_usuario')
            ->leftJoin('asignacion_ambiente as aa', 'aa.id_asignacion_ambiente', '=', 'ii.id_asignacion_ambiente')
            ->leftJoin('ambiente as a', 'a.id_ambiente', '=', 'aa.id_ambiente')
            ->where('ii.id_examen', $id)
            ->orderByDesc('ii.fecha_hora');

        $incidenciasQuery = DB::table('incidencia as i')
            ->leftJoin('estudiante as e', 'e.id_estudiante', '=', 'i.id_estudiante')
            ->leftJoin('usuario as u', 'u.id_usuario', '=', 'i.id_usuario')
            ->where('i.id_examen', $id)
            ->orderByDesc('i.fecha_hora');

        if ($request->user()?->rolCanonico() === 'DOCENTE') {
            $idsEstudiantes = DB::table('docente_asignatura as da')
                ->join('estudiante as est', 'est.id_carrera', '=', 'da.id_carrera')
                ->where('da.id_usuario', $request->user()->id_usuario)
                ->where('da.id_asignatura', $examen->id_asignatura)
                ->select('est.id_estudiante');
            $intentos->whereIn('ii.id_estudiante', $idsEstudiantes);
            $incidenciasQuery->where(function ($query) use ($idsEstudiantes) {
                $query->whereNull('i.id_estudiante')->orWhereIn('i.id_estudiante', $idsEstudiantes);
            });
        } elseif ($request->user()?->rolCanonico() === 'CONTROL_INGRESO') {
            $asignaciones = app(ControladorAccesoService::class)->asignacionesAmbiente((int) $request->user()->id_usuario, $id);
            $intentos->whereIn('ii.id_asignacion_ambiente', $asignaciones);
            $incidenciasQuery->whereIn('i.id_asignacion_ambiente', $asignaciones);
        }

        $intentos = $intentos->get(['ii.id_intento', 'ii.fecha_hora', 'ii.motivo', 'e.id_estudiante', 'e.nombre', 'e.apellido', 'e.ci', 'e.codigo_universitario', 'u.nombre as operador', 'u.apellido as apellido_operador', 'a.nombre as ambiente', 'a.codigo as codigo_ambiente']);

        $incidencias = $incidenciasQuery->get(['i.id_incidencia', 'i.fecha_hora', 'i.tipo', 'i.descripcion', 'e.id_estudiante', 'e.nombre', 'e.apellido', 'u.nombre as operador', 'u.apellido as apellido_operador'])
            ->map(fn ($row) => (object) ((array) $row + ['motivo' => $row->tipo]));

        $data = $intentos->concat($incidencias)->sortByDesc('fecha_hora')->values();
        $expulsiones = DB::table('expulsion as ex')
            ->join('ingreso as i', 'i.id_ingreso', '=', 'ex.id_ingreso')
            ->join('habilitacion as h', 'h.id_habilitacion', '=', 'i.id_habilitacion')
            ->where('i.id_examen', $id);
        if ($request->user()?->rolCanonico() === 'DOCENTE') {
            $idsEstudiantes = DB::table('docente_asignatura as da')
                ->join('estudiante as e', 'e.id_carrera', '=', 'da.id_carrera')
                ->where('da.id_usuario', $request->user()->id_usuario)
                ->where('da.id_asignatura', $examen->id_asignatura)
                ->select('e.id_estudiante');
            $expulsiones->whereIn('h.id_estudiante', $idsEstudiantes);
        } elseif ($request->user()?->rolCanonico() === 'CONTROL_INGRESO') {
            $expulsiones->whereIn(
                DB::raw('COALESCE(h.id_asignacion_ambiente, i.id_asignacion_ambiente)'),
                app(ControladorAccesoService::class)->asignacionesAmbiente((int) $request->user()->id_usuario, $id)
            );
        }

        return response()->json([
            'examen' => ['id_examen' => $examen->id_examen, 'nombre' => $examen->nombre, 'fecha' => $examen->fecha],
            'resumen' => [
                'intentos_rechazados' => $intentos->count(),
                'incidencias' => $incidencias->count(),
                'expulsiones' => $expulsiones->count(),
            ],
            'data' => $data,
        ]);
    }

    private function examenAutorizado(Request $request, int $id): Examen|\Illuminate\Http\JsonResponse
    {
        $examen = Examen::withTrashed()->with('asignatura')->find($id);
        if (!$examen) return response()->json(['message' => 'Examen no encontrado.'], 404);

        $usuario = $request->user();
        if (!$examen->accesiblePara($usuario)) {
            return response()->json(['message' => 'No tiene permisos para consultar este examen.'], 403);
        }
        if ($usuario?->rolCanonico() === 'CONTROL_INGRESO'
            && !app(ControladorAccesoService::class)->puedeAccederExamen((int) $usuario->id_usuario, $id)) {
            return response()->json(['message' => 'No tiene permisos para consultar este examen.'], 403);
        }

        return $examen;
    }

    private function filtrarExamenes($query, array $filters, $usuario, $asignacionesControl): void
    {
        if (isset($filters['id_asignatura'])) $query->where('id_asignatura', $filters['id_asignatura']);
        if (!empty($filters['id_examen'])) $query->where('id_examen', $filters['id_examen']);
        if (!empty($filters['fecha_desde'])) $query->whereDate('fecha', '>=', $filters['fecha_desde']);
        if (!empty($filters['fecha_hasta'])) $query->whereDate('fecha', '<=', $filters['fecha_hasta']);
        if ($usuario?->rolCanonico() === 'DOCENTE') {
            $query->deDocente($usuario);
        } elseif ($usuario?->rolCanonico() === 'CONTROL_INGRESO') {
            $query->whereIn('id_examen', app(ControladorAccesoService::class)->examenesAsignados((int) $usuario->id_usuario));
        }
        if (!empty($filters['id_estudiante']) || !empty($filters['buscar_estudiante'])) {
            $query->whereHas('habilitaciones', function ($habilitaciones) use ($filters, $asignacionesControl) {
                if ($asignacionesControl !== null) {
                    $habilitaciones->whereIn('id_asignacion_ambiente', $asignacionesControl);
                }
                $this->filtrarEstudiantesRelacionados($habilitaciones, $filters);
            });
        }
    }

    private function filtrarEstudiantesRelacionados($query, array $filters): void
    {
        if (!empty($filters['id_estudiante']) || !empty($filters['buscar_estudiante'])) {
            $query->whereHas('estudiante', function ($estudiantes) use ($filters) {
                $this->filtrarEstudianteEloquent($estudiantes, $filters);
            });
        }
    }

    private function filtrarEstudianteEloquent($query, array $filters): void
    {
        if (!empty($filters['id_estudiante'])) $query->where('id_estudiante', $filters['id_estudiante']);
        if (!empty($filters['buscar_estudiante'])) {
            $termino = trim($filters['buscar_estudiante']);
            $operador = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where(function ($q) use ($termino, $operador) {
                $like = "%{$termino}%";
                $q->where('nombre', $operador, $like)
                    ->orWhere('apellido', $operador, $like)
                    ->orWhere('ci', $operador, $like)
                    ->orWhere('codigo_universitario', $operador, $like);
            });
        }
    }

    private function filtrarEventos($query, array $filters, $usuario, string $examenAlias, string $estudianteAlias, string $fechaColumna, ?string $asignacionExpr = null): void
    {
        if (isset($filters['id_asignatura'])) $query->where("{$examenAlias}.id_asignatura", $filters['id_asignatura']);
        if (!empty($filters['id_examen'])) $query->where("{$examenAlias}.id_examen", $filters['id_examen']);
        if (!empty($filters['fecha_desde'])) $query->whereDate($fechaColumna, '>=', $filters['fecha_desde']);
        if (!empty($filters['fecha_hasta'])) $query->whereDate($fechaColumna, '<=', $filters['fecha_hasta']);
        if (!empty($filters['id_estudiante'])) $query->where("{$estudianteAlias}.id_estudiante", $filters['id_estudiante']);
        if (!empty($filters['buscar_estudiante'])) {
            $termino = trim($filters['buscar_estudiante']);
            $operador = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $like = "%{$termino}%";
            $query->where(function ($q) use ($estudianteAlias, $operador, $like) {
                $q->where("{$estudianteAlias}.nombre", $operador, $like)
                    ->orWhere("{$estudianteAlias}.apellido", $operador, $like)
                    ->orWhere("{$estudianteAlias}.ci", $operador, $like)
                    ->orWhere("{$estudianteAlias}.codigo_universitario", $operador, $like);
            });
        }
        if ($usuario?->rolCanonico() === 'DOCENTE') {
            $idUsuario = (int) $usuario->id_usuario;
            $query->where("{$examenAlias}.id_docente", $idUsuario);
            $query->whereExists(function ($sub) use ($idUsuario, $examenAlias, $estudianteAlias) {
                $sub->selectRaw('1')->from('docente_asignatura as da')
                    ->whereColumn('da.id_asignatura', "{$examenAlias}.id_asignatura")
                    ->where('da.id_usuario', $idUsuario)
                    ->where(function ($carrera) use ($estudianteAlias) {
                        $carrera->whereNull("{$estudianteAlias}.id_estudiante")
                            ->orWhereColumn('da.id_carrera', "{$estudianteAlias}.id_carrera");
                    });
            });
        } elseif ($usuario?->rolCanonico() === 'CONTROL_INGRESO' && $asignacionExpr !== null) {
            $query->whereIn(
                DB::raw($asignacionExpr),
                app(ControladorAccesoService::class)->asignacionesDelRegistro((int) $usuario->id_usuario, $examenAlias)
            );
        }
    }

    private function filtrarTipoAsistencia($query, string $tipo): void
    {
        match ($tipo) {
            'AUSENTE' => $query->whereNull('i.id_ingreso'),
            'EXPULSADO' => $query->whereNotNull('exp.id_expulsion'),
            'PRESENTE', 'EN_SALA' => $query->whereNotNull('i.id_ingreso')->whereNull('exp.id_expulsion'),
            'RECHAZADO' => $query->whereRaw('1 = 0'),
            default => null,
        };
    }

    private function consultaIngresosConfirmados(array $filters, $usuario)
    {
        $query = DB::table('ingreso as i')
            ->join('habilitacion as h', 'h.id_habilitacion', '=', 'i.id_habilitacion')
            ->join('estudiante as est', 'est.id_estudiante', '=', 'h.id_estudiante')
            ->join('examen as ex', 'ex.id_examen', '=', 'i.id_examen')
            ->leftJoin('expulsion as exp', 'exp.id_ingreso', '=', 'i.id_ingreso')
            ->leftJoin('usuario as u', 'u.id_usuario', '=', 'i.id_usuario')
            ->leftJoin('asignacion_ambiente as aa', 'aa.id_asignacion_ambiente', '=', 'i.id_asignacion_ambiente')
            ->leftJoin('ambiente as a', 'a.id_ambiente', '=', 'aa.id_ambiente');

        $this->filtrarEventos($query, $filters, $usuario, 'ex', 'est', 'i.fecha_hora', 'i.id_asignacion_ambiente');
        if (($filters['tipo_ingreso'] ?? null) === 'RECHAZADO' || ($filters['tipo_ingreso'] ?? null) === 'AUSENTE') {
            $query->whereRaw('1 = 0');
        } elseif (($filters['tipo_ingreso'] ?? null) === 'EXPULSADO') {
            $query->whereNotNull('exp.id_expulsion');
        } elseif (in_array(($filters['tipo_ingreso'] ?? null), ['EN_SALA', 'PRESENTE'], true)) {
            $query->whereNull('exp.id_expulsion');
        }

        return $query->select([
            DB::raw("'INGRESO' as tipo_registro"), 'i.id_ingreso as id_registro', 'i.id_examen', 'ex.nombre as examen',
            'ex.fecha as fecha_examen', 'i.fecha_hora', 'est.id_estudiante', 'est.nombre as estudiante_nombre',
            'est.apellido as estudiante_apellido', 'est.ci', 'est.codigo_universitario',
            DB::raw("CASE WHEN exp.id_expulsion IS NULL THEN 'EN_SALA' ELSE 'EXPULSADO' END as tipo_ingreso"),
            DB::raw("CASE WHEN exp.id_expulsion IS NULL THEN 'Ingreso confirmado' ELSE exp.motivo END as descripcion"),
            'u.id_usuario as id_operador', 'u.nombre as operador_nombre', 'u.apellido as operador_apellido', 'a.nombre as ambiente',
        ]);
    }

    private function consultaIntentosRechazados(array $filters, $usuario)
    {
        $query = DB::table('intento_ingreso as ii')
            ->join('examen as ex', 'ex.id_examen', '=', 'ii.id_examen')
            ->leftJoin('estudiante as est', 'est.id_estudiante', '=', 'ii.id_estudiante')
            ->leftJoin('usuario as u', 'u.id_usuario', '=', 'ii.id_usuario')
            ->leftJoin('asignacion_ambiente as aa', 'aa.id_asignacion_ambiente', '=', 'ii.id_asignacion_ambiente')
            ->leftJoin('ambiente as a', 'a.id_ambiente', '=', 'aa.id_ambiente');

        $this->filtrarEventos($query, $filters, $usuario, 'ex', 'est', 'ii.fecha_hora', 'ii.id_asignacion_ambiente');
        if (in_array(($filters['tipo_ingreso'] ?? null), ['EN_SALA', 'PRESENTE', 'EXPULSADO', 'AUSENTE'], true)) {
            $query->whereRaw('1 = 0');
        }

        return $query->select([
            DB::raw("'INTENTO_RECHAZADO' as tipo_registro"), 'ii.id_intento as id_registro', 'ii.id_examen', 'ex.nombre as examen',
            'ex.fecha as fecha_examen', 'ii.fecha_hora', 'est.id_estudiante', 'est.nombre as estudiante_nombre',
            'est.apellido as estudiante_apellido', 'est.ci', 'est.codigo_universitario',
            DB::raw("'RECHAZADO' as tipo_ingreso"), 'ii.motivo as descripcion',
            'u.id_usuario as id_operador', 'u.nombre as operador_nombre', 'u.apellido as operador_apellido', 'a.nombre as ambiente',
        ]);
    }
}
