<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ControladorExamen;
use App\Models\Examen;
use App\Models\Usuario;
use App\Services\AuditoriaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ExamenControladorController extends Controller
{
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

    public function candidatos(Request $request, int $examen): JsonResponse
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

        return response()->json(['data' => $usuarios]);
    }

    public function store(Request $request, int $examen): JsonResponse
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

        if (!$this->esControladorActivo((int) $data['id_usuario'])
            || !$this->controladorAdministradoPorSolicitante($request, (int) $data['id_usuario'])) {
            return response()->json([
                'message' => 'Seleccione un controlador activo bajo su responsabilidad.',
            ], 422);
        }

        if ($this->asignacionDuplicada($examenActual, (int) $data['id_usuario'], $data['id_asignacion_ambiente'] ?? null)) {
            return response()->json(['message' => 'El controlador ya está asignado a este examen.'], 409);
        }

        try {
            $asignacion = DB::transaction(function () use ($data, $examenActual, $request) {
                $asignacion = ControladorExamen::create([
                    'id_examen' => $examenActual->id_examen,
                    'id_usuario' => (int) $data['id_usuario'],
                    'id_asignacion_ambiente' => (int) $data['id_asignacion_ambiente'],
                ]);

                AuditoriaService::registrar(
                    $request->user()->id_usuario,
                    'CREACION',
                    'CONTROLADOR_EXAMEN',
                    $asignacion->id_controlador_examen,
                    'EXITO',
                    "Controlador {$asignacion->id_usuario} asignado al examen {$examenActual->id_examen}."
                );

                return $asignacion;
            });
        } catch (QueryException $exception) {
            if ($this->esConflictoUnico($exception)) {
                return response()->json(['message' => 'El controlador ya está asignado a esta aula del examen.'], 409);
            }

            throw $exception;
        }

        return response()->json([
            'message' => 'Controlador asignado correctamente.',
            'asignacion' => $asignacion->load([
                'usuario:id_usuario,nombre,apellido,correo,estado',
                'asignacionAmbiente.ambiente',
            ]),
        ], 201);
    }

    public function update(Request $request, int $examen, int $controlador): JsonResponse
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

        if (!$this->esControladorActivo((int) $data['id_usuario'])
            || !$this->controladorAdministradoPorSolicitante($request, (int) $data['id_usuario'])) {
            return response()->json([
                'message' => 'Seleccione un controlador activo bajo su responsabilidad.',
            ], 422);
        }

        $ambiente = (int) $data['id_asignacion_ambiente'];
        if ($this->asignacionDuplicada($examenActual, (int) $data['id_usuario'], $ambiente, $asignacion->id_controlador_examen)) {
            return response()->json(['message' => 'El controlador ya está asignado a este examen.'], 409);
        }

        try {
            $asignacion->update([
                'id_usuario' => (int) $data['id_usuario'],
                'id_asignacion_ambiente' => $ambiente,
            ]);
        } catch (QueryException $exception) {
            if ($this->esConflictoUnico($exception)) {
                return response()->json(['message' => 'El controlador ya está asignado a esta aula del examen.'], 409);
            }

            throw $exception;
        }

        AuditoriaService::registrar(
            $request->user()->id_usuario,
            'MODIFICACION',
            'CONTROLADOR_EXAMEN',
            $asignacion->id_controlador_examen,
            'EXITO',
            "Asignación de controlador modificada para el examen {$examenActual->id_examen}."
        );

        return response()->json([
            'message' => 'Asignación de controlador actualizada correctamente.',
            'asignacion' => $asignacion->load([
                'usuario:id_usuario,nombre,apellido,correo,estado',
                'asignacionAmbiente.ambiente',
            ]),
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
