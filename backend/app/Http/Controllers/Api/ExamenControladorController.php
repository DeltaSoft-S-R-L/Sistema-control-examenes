<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ControladorExamen;
use App\Models\Examen;
use App\Models\Usuario;
use App\Services\AuditoriaService;
use App\Services\ControladorDisponibilidadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ExamenControladorController extends Controller
{
    public function examenesGestionables(Request $request): JsonResponse
    {
        $perPage = min(max((int) $request->input('per_page', 20), 1), 100);

        $examenes = Examen::query()
            ->with('asignatura:id_asignatura,nombre')
            ->select(['id_examen', 'id_asignatura', 'nombre', 'fecha', 'hora_inicio', 'estado'])
            ->orderByDesc('fecha')
            ->orderBy('hora_inicio')
            ->paginate($perPage);

        return response()->json($examenes);
    }

    public function index(Request $request, int $examen): JsonResponse
    {
        $examenActual = $this->examenAutorizado($request, $examen);
        if ($examenActual instanceof JsonResponse) {
            return $examenActual;
        }

        $asignaciones = ControladorExamen::query()
            ->with(['usuario:id_usuario,nombre,apellido,correo,estado', 'asignacionAmbiente.ambiente'])
            ->where('id_examen', $examenActual->id_examen)
            ->orderBy('id_controlador_examen')
            ->get();

        $ambientes = $examenActual->asignacionesAmbiente()
            ->with('ambiente:id_ambiente,nombre,codigo')
            ->orderBy('id_asignacion_ambiente')
            ->get(['id_asignacion_ambiente', 'id_examen', 'id_ambiente']);

        return response()->json([
            'data' => $asignaciones,
            'ambientes' => $ambientes,
        ]);
    }

    public function candidatos(
        Request $request,
        int $examen,
        ControladorDisponibilidadService $disponibilidad
    ): JsonResponse
    {
        $examenActual = $this->examenAutorizado($request, $examen);
        if ($examenActual instanceof JsonResponse) {
            return $examenActual;
        }

        $usuarios = Usuario::query()
            ->with('rol:id_rol,nombre')
            ->where('estado', 'ACTIVO')
            ->whereHas('rol', fn ($query) => $query->where('nombre', 'CONTROL_INGRESO'));

        if (strtoupper((string) $request->user()?->rol?->nombre) !== 'ADMINISTRADOR') {
            $usuarios->whereIn('id_usuario', function ($propiedad) use ($request) {
                $propiedad->select('id_controlador')
                    ->from('docente_controlador')
                    ->where('id_docente', $request->user()->id_usuario);
            });
        }

        $usuarios = $usuarios->orderBy('apellido')
            ->orderBy('nombre')
            ->get(['id_usuario', 'nombre', 'apellido', 'correo', 'id_rol']);

        $conflictos = $disponibilidad->conflictos(
            $usuarios->pluck('id_usuario')->map(fn ($id) => (int) $id)->all(),
            $examenActual->fecha->toDateString(),
            (string) $examenActual->hora_inicio,
            (int) $examenActual->duracion_minutos
        );

        $usuarios = $usuarios->map(function (Usuario $usuario) use ($conflictos) {
            $conflicto = $conflictos[(int) $usuario->id_usuario] ?? null;

            return array_merge($usuario->toArray(), [
                'disponible' => $conflicto === null,
                'conflicto_horario' => $conflicto,
                'motivo_no_disponible' => $conflicto
                    ? 'Tiene otra asignación que se superpone con este horario.'
                    : null,
            ]);
        });

        return response()->json(['data' => $usuarios]);
    }

    public function store(
        Request $request,
        int $examen,
        ControladorDisponibilidadService $disponibilidad
    ): JsonResponse
    {
        $examenActual = $this->examenAutorizado($request, $examen);
        if ($examenActual instanceof JsonResponse) {
            return $examenActual;
        }

        $data = $request->validate([
            'id_usuario' => ['required', 'integer', 'exists:usuario,id_usuario'],
            'id_asignacion_ambiente' => [
                'required',
                'integer',
                Rule::exists('asignacion_ambiente', 'id_asignacion_ambiente')
                    ->where('id_examen', $examenActual->id_examen),
            ],
        ]);

        try {
            $resultado = DB::transaction(function () use ($data, $examenActual, $request, $disponibilidad) {
                // El examen serializa la asignación con cambios concurrentes de
                // horario; la fila del usuario serializa asignaciones entre exámenes.
                $examenBloqueado = Examen::query()
                    ->whereKey($examenActual->id_examen)
                    ->lockForUpdate()
                    ->first();
                if (!$examenBloqueado) {
                    return ['error' => ['message' => 'Examen no encontrado.'], 'status' => 404];
                }

                $idControlador = (int) $data['id_usuario'];
                $controladorBloqueado = Usuario::query()
                    ->whereKey($idControlador)
                    ->lockForUpdate()
                    ->first();
                if (!$controladorBloqueado
                    || !$this->esControladorActivo($idControlador)
                    || !$this->controladorAdministradoPorSolicitante($request, $idControlador)) {
                    return [
                        'error' => ['message' => 'Seleccione un controlador activo bajo su responsabilidad.'],
                        'status' => 422,
                    ];
                }

                if ($this->asignacionDuplicada(
                    $examenBloqueado,
                    $idControlador,
                    (int) $data['id_asignacion_ambiente']
                )) {
                    return ['error' => ['message' => 'El controlador ya está asignado a esta aula del examen.'], 'status' => 409];
                }

                $conflicto = $disponibilidad->conflictos(
                    [$idControlador],
                    $examenBloqueado->fecha->toDateString(),
                    (string) $examenBloqueado->hora_inicio,
                    (int) $examenBloqueado->duracion_minutos
                )[$idControlador] ?? null;
                if ($conflicto) {
                    return [
                        'error' => [
                            'message' => 'El controlador no está disponible porque ya tiene una asignación en un horario superpuesto.',
                            'conflicto_horario' => $conflicto,
                        ],
                        'status' => 409,
                    ];
                }

                $asignacion = ControladorExamen::create([
                    'id_examen' => $examenBloqueado->id_examen,
                    'id_usuario' => $idControlador,
                    'id_asignacion_ambiente' => (int) $data['id_asignacion_ambiente'],
                ]);

                AuditoriaService::registrar(
                    $request->user()->id_usuario,
                    'CREACION',
                    'CONTROLADOR_EXAMEN',
                    $asignacion->id_controlador_examen,
                    'EXITO',
                    "Controlador {$asignacion->id_usuario} asignado al examen {$examenBloqueado->id_examen}."
                );

                return ['asignacion' => $asignacion];
            });
        } catch (QueryException $exception) {
            if ($this->esConflictoUnico($exception)) {
                return response()->json(['message' => 'El controlador ya está asignado a esta aula del examen.'], 409);
            }

            throw $exception;
        }

        if (isset($resultado['error'])) {
            return response()->json($resultado['error'], $resultado['status']);
        }

        $asignacion = $resultado['asignacion'];
        $asignacion->load([
            'usuario:id_usuario,nombre,apellido,correo,estado',
            'asignacionAmbiente.ambiente',
        ]);
        return response()->json([
            'message' => 'Controlador asignado correctamente.',
            'asignacion' => $asignacion,
        ], 201);
    }

    public function update(
        Request $request,
        int $examen,
        int $controlador,
        ControladorDisponibilidadService $disponibilidad
    ): JsonResponse
    {
        $examenActual = $this->examenAutorizado($request, $examen);
        if ($examenActual instanceof JsonResponse) {
            return $examenActual;
        }

        $asignacion = ControladorExamen::query()
            ->where('id_examen', $examenActual->id_examen)
            ->find($controlador);
        if (!$asignacion) {
            return response()->json(['message' => 'La asignación no pertenece a este examen.'], 404);
        }

        $data = $request->validate([
            'id_usuario' => ['required', 'integer', 'exists:usuario,id_usuario'],
            'id_asignacion_ambiente' => [
                'required',
                'integer',
                Rule::exists('asignacion_ambiente', 'id_asignacion_ambiente')
                    ->where('id_examen', $examenActual->id_examen),
            ],
        ]);

        try {
            $resultado = DB::transaction(function () use ($data, $examenActual, $asignacion, $request, $disponibilidad) {
                $examenBloqueado = Examen::query()
                    ->whereKey($examenActual->id_examen)
                    ->lockForUpdate()
                    ->first();
                $asignacionBloqueada = ControladorExamen::query()
                    ->where('id_examen', $examenActual->id_examen)
                    ->lockForUpdate()
                    ->find($asignacion->id_controlador_examen);
                if (!$examenBloqueado || !$asignacionBloqueada) {
                    return ['error' => ['message' => 'La asignación ya no existe.'], 'status' => 404];
                }

                $idControlador = (int) $data['id_usuario'];
                $controladorBloqueado = Usuario::query()
                    ->whereKey($idControlador)
                    ->lockForUpdate()
                    ->first();
                if (!$controladorBloqueado
                    || !$this->esControladorActivo($idControlador)
                    || !$this->controladorAdministradoPorSolicitante($request, $idControlador)) {
                    return [
                        'error' => ['message' => 'Seleccione un controlador activo bajo su responsabilidad.'],
                        'status' => 422,
                    ];
                }

                $ambiente = (int) $data['id_asignacion_ambiente'];
                if ($this->asignacionDuplicada(
                    $examenBloqueado,
                    $idControlador,
                    $ambiente,
                    $asignacionBloqueada->id_controlador_examen
                )) {
                    return ['error' => ['message' => 'El controlador ya está asignado a esta aula del examen.'], 'status' => 409];
                }

                $conflicto = $disponibilidad->conflictos(
                    [$idControlador],
                    $examenBloqueado->fecha->toDateString(),
                    (string) $examenBloqueado->hora_inicio,
                    (int) $examenBloqueado->duracion_minutos,
                    null,
                    (int) $asignacionBloqueada->id_controlador_examen
                )[$idControlador] ?? null;
                if ($conflicto) {
                    return [
                        'error' => [
                            'message' => 'El controlador no está disponible porque ya tiene una asignación en un horario superpuesto.',
                            'conflicto_horario' => $conflicto,
                        ],
                        'status' => 409,
                    ];
                }

                $asignacionBloqueada->update([
                    'id_usuario' => $idControlador,
                    'id_asignacion_ambiente' => $ambiente,
                ]);

                AuditoriaService::registrar(
                    $request->user()->id_usuario,
                    'MODIFICACION',
                    'CONTROLADOR_EXAMEN',
                    $asignacionBloqueada->id_controlador_examen,
                    'EXITO',
                    "Asignación de controlador modificada para el examen {$examenBloqueado->id_examen}."
                );

                return ['asignacion' => $asignacionBloqueada];
            });
        } catch (QueryException $exception) {
            if ($this->esConflictoUnico($exception)) {
                return response()->json(['message' => 'El controlador ya está asignado a esta aula del examen.'], 409);
            }

            throw $exception;
        }

        if (isset($resultado['error'])) {
            return response()->json($resultado['error'], $resultado['status']);
        }

        $asignacion = $resultado['asignacion'];
        $asignacion->load([
            'usuario:id_usuario,nombre,apellido,correo,estado',
            'asignacionAmbiente.ambiente',
        ]);
        return response()->json([
            'message' => 'Asignación de controlador actualizada correctamente.',
            'asignacion' => $asignacion,
        ]);
    }

    public function destroy(Request $request, int $examen, int $controlador): JsonResponse
    {
        $examenActual = $this->examenAutorizado($request, $examen);
        if ($examenActual instanceof JsonResponse) {
            return $examenActual;
        }

        $asignacion = ControladorExamen::query()
            ->where('id_examen', $examenActual->id_examen)
            ->find($controlador);
        if (!$asignacion) {
            return response()->json(['message' => 'La asignación no pertenece a este examen.'], 404);
        }

        $idUsuario = (int) $request->user()->id_usuario;
        $idAsignacion = (int) $asignacion->id_controlador_examen;
        $asignacion->delete();

        AuditoriaService::registrar(
            $idUsuario,
            'ELIMINACION',
            'CONTROLADOR_EXAMEN',
            $idAsignacion,
            'EXITO',
            "Controlador retirado del examen {$examenActual->id_examen}."
        );

        return response()->json(['message' => 'Controlador retirado del examen.']);
    }

    private function examenAutorizado(Request $request, int $idExamen): Examen|JsonResponse
    {
        $examen = Examen::find($idExamen);
        if (!$examen) {
            return response()->json(['message' => 'Examen no encontrado.'], 404);
        }

        if (strtoupper((string) $request->user()?->rol?->nombre) === 'ADMINISTRADOR') {
            return $examen;
        }

        $asignado = DB::table('docente_asignatura')
            ->where('id_usuario', $request->user()->id_usuario)
            ->where('id_asignatura', $examen->id_asignatura)
            ->exists();

        if (!$asignado) {
            return response()->json(['message' => 'No tiene permisos para gestionar controladores de este examen.'], 403);
        }

        return $examen;
    }

    private function controladorAdministradoPorSolicitante(Request $request, int $idUsuario): bool
    {
        if (strtoupper((string) $request->user()?->rol?->nombre) === 'ADMINISTRADOR') {
            return true;
        }

        return DB::table('docente_controlador')
            ->where('id_docente', $request->user()->id_usuario)
            ->where('id_controlador', $idUsuario)
            ->exists();
    }

    private function esControladorActivo(int $idUsuario): bool
    {
        return Usuario::query()
            ->where('id_usuario', $idUsuario)
            ->where('estado', 'ACTIVO')
            ->whereHas('rol', fn ($query) => $query->where('nombre', 'CONTROL_INGRESO'))
            ->exists();
    }

    private function asignacionDuplicada(Examen $examen, int $idUsuario, ?int $idAsignacionAmbiente, ?int $excepto = null): bool
    {
        return ControladorExamen::query()
            ->where('id_examen', $examen->id_examen)
            ->where('id_usuario', $idUsuario)
            ->where('id_asignacion_ambiente', $idAsignacionAmbiente)
            ->when($excepto, fn ($query) => $query->where('id_controlador_examen', '<>', $excepto))
            ->exists();
    }

    private function esConflictoUnico(QueryException $exception): bool
    {
        $mensaje = strtolower($exception->getMessage());

        return str_contains($mensaje, 'controlador_examen')
            && (str_contains($mensaje, 'unique') || str_contains($mensaje, 'duplicate key'));
    }

}
