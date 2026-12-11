<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreExamenRequest;
use App\Http\Requests\UpdateExamenRequest;
use App\Models\AsignacionAmbiente;
use App\Models\Auditoria;
use App\Models\Examen;
use App\Models\Usuario;
use App\Services\AuditoriaService;
use App\Services\ControladorAccesoService;
use App\Services\ControladorDisponibilidadService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ExamenController extends Controller
{
    private function docenteTieneMateria($usuario, int $idAsignatura): bool
    {
        $rol = strtoupper($usuario?->rol?->nombre ?? '');
        if (in_array($rol, ['CONTROL', 'CONTROL_INGRESO', 'OPERADOR'], true)) {
            return true;
        }

        if ($rol !== 'DOCENTE') {
            return false;
        }

        return DB::table('docente_asignatura')
            ->where('id_usuario', $usuario->id_usuario)
            ->where('id_asignatura', $idAsignatura)
            ->exists();
    }

    private function escaparLike(string $valor): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $valor);
    }

    // ─────────────────────────────────────────────
    // GET /api/examenes
    // Parámetros opcionales: ?estado=&fecha=&id_asignatura=&buscar=
    // ─────────────────────────────────────────────
    public function index(Request $request, ControladorAccesoService $controladorAcceso)
    {
        $usuario = $request->user();
        $rol = strtoupper($usuario?->rol?->nombre ?? '');

        $query = Examen::query()->with('asignatura');

        if ($rol === 'DOCENTE') {
            $query->whereIn('id_asignatura', function ($sub) use ($usuario) {
                $sub->select('id_asignatura')
                    ->from('docente_asignatura')
                    ->where('id_usuario', $usuario->id_usuario);
            });
            $query->with('asignacionesAmbiente.ambiente');
        } elseif ($rol === 'CONTROL_INGRESO') {
            $idUsuario = (int) $usuario->id_usuario;
            $query->whereIn('id_examen', $controladorAcceso->examenesAsignados($idUsuario));
            $asignacionesPermitidas = $controladorAcceso->asignacionesAmbiente($idUsuario);
            $query->with(['asignacionesAmbiente' => function ($asignaciones) use ($asignacionesPermitidas) {
                $asignaciones->whereIn('id_asignacion_ambiente', $asignacionesPermitidas)
                    ->with('ambiente');
            }]);
        } else {
            $query->with('asignacionesAmbiente.ambiente');
        }

        if ($request->filled('estado')) {
            $query->where('estado', strtoupper($request->estado));
        }

        if ($request->filled('fecha')) {
            $query->whereDate('fecha', $request->fecha);
        }

        if ($request->filled('id_asignatura')) {
            $query->where('id_asignatura', $request->id_asignatura);
        }

        if ($request->filled('buscar')) {
            $q = $this->escaparLike($request->buscar);
            $like = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where(function ($sub) use ($q, $like) {
                $sub->where('nombre', $like, "%{$q}%")
                    ->orWhere('descripcion', $like, "%{$q}%");
            });
        }

        $perPage = min(max((int) $request->input('per_page', 20), 1), 100);

        return response()->json($query->orderBy('fecha', 'desc')->paginate($perPage));
    }

    // ─────────────────────────────────────────────
    // POST /api/examenes (Crear Examen con Auditoría)
    // ─────────────────────────────────────────────
    public function store(StoreExamenRequest $request)
    {
        $usuario = $request->user();
        $data = $request->validated();

        if (!$this->docenteTieneMateria($usuario, (int) $data['id_asignatura'])) {
            return response()->json([
                'message' => 'No tiene asignada esta materia para programar exámenes.',
            ], 403);
        }

        $examen = DB::transaction(function () use ($data, $request) {
            $idAmbientes = [];
            if (!empty($data['id_ambientes']) && is_array($data['id_ambientes'])) {
                $idAmbientes = array_unique(array_filter(array_map('intval', $data['id_ambientes'])));
            } elseif (!empty($data['id_ambiente'])) {
                $idAmbientes = [(int) $data['id_ambiente']];
            }
            unset($data['id_ambiente'], $data['id_ambientes']);

            $examen = Examen::create($data);

            foreach ($idAmbientes as $idAmb) {
                AsignacionAmbiente::create([
                    'id_examen' => $examen->id_examen,
                    'id_ambiente' => $idAmb,
                ]);
            }

            $examenCargado = $examen->load(['asignatura', 'asignacionesAmbiente.ambiente']);
            $nombresAmbientes = $examenCargado->asignacionesAmbiente->pluck('ambiente.nombre')->filter()->join(', ');
            $ambienteInfo = !empty($nombresAmbientes) ? $nombresAmbientes : 'Sin ambiente';

            AuditoriaService::registrar(
                $request->user()?->id_usuario,
                'CREACION',
                'EXAMEN',
                $examen->id_examen,
                'EXITO',
                "Creación de examen '{$examen->nombre}' (Fecha: {$examen->fecha->format('Y-m-d')}, Hora: {$examen->hora_inicio}, Duración: {$examen->duracion_minutos}m, Estado: {$examen->estado}, Foto requerida: ".(!empty($examen->requiere_foto) ? 'Sí' : 'No').", Ambiente: {$ambienteInfo})."
            );

            return $examenCargado;
        });

        return response()->json([
            'message' => 'Examen creado correctamente.',
            'examen' => $examen,
        ], 201);
    }

    // ─────────────────────────────────────────────
    // GET /api/examenes/{id}
    // ─────────────────────────────────────────────
    public function show(Request $request, string $id, ControladorAccesoService $controladorAcceso)
    {
        $usuario = $request->user();
        $usuario->loadMissing('rol');
        $rol = strtoupper((string) $usuario->rol?->nombre);

        if ($rol === 'CONTROL_INGRESO'
            && !$controladorAcceso->puedeAccederExamen((int) $usuario->id_usuario, (int) $id)) {
            return response()->json(['message' => 'No tiene permisos para consultar este examen.'], 403);
        }

        $query = Examen::query()->with(['asignatura', 'reglas']);
        if ($rol === 'CONTROL_INGRESO') {
            $ambientesPermitidos = $controladorAcceso->asignacionesAmbiente((int) $usuario->id_usuario, (int) $id);
            $query->with([
                'asignacionesAmbiente' => function ($asignaciones) use ($ambientesPermitidos) {
                    $asignaciones->whereIn('id_asignacion_ambiente', $ambientesPermitidos)
                        ->with('ambiente');
                },
                'habilitaciones' => function ($habilitaciones) use ($ambientesPermitidos) {
                    $habilitaciones->whereIn('id_asignacion_ambiente', $ambientesPermitidos)
                        ->with('estudiante');
                },
            ]);
        } else {
            $query->with(['asignacionesAmbiente.ambiente', 'habilitaciones.estudiante']);
        }
        $examen = $query->findOrFail($id);

        if ($rol === 'DOCENTE' && !$this->docenteTieneMateria($usuario, (int) $examen->id_asignatura)) {
            return response()->json([
                'message' => 'No tiene permisos para consultar este examen.',
            ], 403);
        }

        return response()->json($examen);
    }

    // ─────────────────────────────────────────────
    // PUT/PATCH /api/examenes/{id} (Modificar Examen con Auditoría)
    // ─────────────────────────────────────────────
    public function update(
        UpdateExamenRequest $request,
        string $id,
        ControladorDisponibilidadService $disponibilidad
    )
    {
        $usuario = $request->user();
        $examen = Examen::findOrFail($id);

        if (!$this->docenteTieneMateria($usuario, (int) $examen->id_asignatura)) {
            return response()->json([
                'message' => 'No tiene permisos para modificar este examen.',
            ], 403);
        }

        $data = $request->validated();
        if (isset($data['id_asignatura']) && !$this->docenteTieneMateria($usuario, (int) $data['id_asignatura'])) {
            return response()->json([
                'message' => 'No tiene asignada la materia seleccionada.',
            ], 403);
        }

        $resultado = DB::transaction(function () use ($data, $id, $request, $disponibilidad) {
            // La misma fila de examen se bloquea antes de asignar controladores,
            // de modo que un cambio de horario no compita con una asignación nueva.
            $examen = Examen::query()->whereKey($id)->lockForUpdate()->firstOrFail();
            $valoresPrevios = [
                'nombre' => $examen->nombre,
                'fecha' => $examen->fecha?->format('Y-m-d'),
                'hora_inicio' => $examen->hora_inicio,
                'duracion_minutos' => $examen->duracion_minutos,
                'estado' => $examen->estado,
                'id_asignatura' => $examen->id_asignatura,
                'requiere_foto' => $examen->requiere_foto,
            ];

            $fechaNueva = $data['fecha'] ?? $examen->fecha->format('Y-m-d');
            $horaNueva = $data['hora_inicio'] ?? substr((string) $examen->hora_inicio, 0, 5);
            $duracionNueva = (int) ($data['duracion_minutos'] ?? $examen->duracion_minutos);
            $estadoNuevo = strtoupper((string) ($data['estado'] ?? $examen->estado));
            $cambiaHorario = $fechaNueva !== $examen->fecha->format('Y-m-d')
                || $horaNueva !== substr((string) $examen->hora_inicio, 0, 5)
                || $duracionNueva !== (int) $examen->duracion_minutos;

            $reactivaExamen = strtoupper((string) $examen->estado) === 'CANCELADO'
                && $estadoNuevo !== 'CANCELADO';
            if (($cambiaHorario || $reactivaExamen) && $estadoNuevo !== 'CANCELADO') {
                $asignaciones = DB::table('controlador_examen')
                    ->where('id_examen', $examen->id_examen)
                    ->orderBy('id_usuario')
                    ->lockForUpdate()
                    ->get(['id_usuario']);
                $idControladores = $asignaciones->pluck('id_usuario')
                    ->map(fn ($idUsuario) => (int) $idUsuario)
                    ->unique()
                    ->sort()
                    ->values()
                    ->all();

                if ($idControladores !== []) {
                    $usuarios = Usuario::query()
                        ->whereIn('id_usuario', $idControladores)
                        ->orderBy('id_usuario')
                        ->lockForUpdate()
                        ->get(['id_usuario', 'nombre', 'apellido'])
                        ->keyBy('id_usuario');
                    $conflictos = $disponibilidad->conflictos(
                        $idControladores,
                        $fechaNueva,
                        $horaNueva,
                        $duracionNueva,
                        (int) $examen->id_examen
                    );

                    foreach ($idControladores as $idControlador) {
                        if (!isset($conflictos[$idControlador])) {
                            continue;
                        }

                        $nombre = $usuarios->get($idControlador);
                        $nombre = $nombre
                            ? trim($nombre->nombre.' '.$nombre->apellido)
                            : 'Un controlador asignado';

                        return [
                            'error' => [
                                'message' => "No se puede cambiar el horario: {$nombre} tiene otra asignación en un intervalo superpuesto.",
                                'conflicto_horario' => $conflictos[$idControlador],
                            ],
                            'status' => 409,
                        ];
                    }
                }
            }

            $actualizarAmbientes = false;
            $idAmbientes = [];
            if (array_key_exists('id_ambientes', $data)) {
                $actualizarAmbientes = true;
                $idAmbientes = is_array($data['id_ambientes'])
                    ? array_unique(array_filter(array_map('intval', $data['id_ambientes'])))
                    : [];
                unset($data['id_ambientes']);
            }
            if (array_key_exists('id_ambiente', $data)) {
                if (!$actualizarAmbientes) {
                    $actualizarAmbientes = true;
                    $idAmbientes = $data['id_ambiente'] ? [(int) $data['id_ambiente']] : [];
                }
                unset($data['id_ambiente']);
            }

            if ($actualizarAmbientes) {
                if (empty($idAmbientes)) {
                    AsignacionAmbiente::where('id_examen', $examen->id_examen)->delete();
                } else {
                    AsignacionAmbiente::where('id_examen', $examen->id_examen)
                        ->whereNotIn('id_ambiente', $idAmbientes)
                        ->delete();
                }

                foreach ($idAmbientes as $idAmb) {
                    AsignacionAmbiente::firstOrCreate([
                        'id_examen' => $examen->id_examen,
                        'id_ambiente' => $idAmb,
                    ]);
                }
            }

            $examen->update($data);
            $examen->refresh();

            $cambios = [];
            foreach ($data as $campo => $valorNuevo) {
                $valorPrevio = $valoresPrevios[$campo] ?? null;
                if ($valorPrevio != $valorNuevo) {
                    $cambios[] = "{$campo}: '{$valorPrevio}' => '{$valorNuevo}'";
                }
            }
            $detalleCambios = $cambios !== []
                ? implode(', ', $cambios)
                : 'Actualización de datos generales';

            AuditoriaService::registrar(
                $request->user()?->id_usuario,
                'MODIFICACION',
                'EXAMEN',
                $examen->id_examen,
                'EXITO',
                "Modificación de examen '{$examen->nombre}' (ID: {$examen->id_examen}). Cambios: [{$detalleCambios}]."
            );

            return ['examen' => $examen->load(['asignatura', 'asignacionesAmbiente.ambiente'])];
        });

        if (isset($resultado['error'])) {
            return response()->json($resultado['error'], $resultado['status']);
        }

        $examen = $resultado['examen'];

        return response()->json([
            'message' => 'Examen actualizado correctamente.',
            'examen'  => $examen->load(['asignatura', 'asignacionesAmbiente.ambiente']),
        ]);
    }

    // ─────────────────────────────────────────────
    // DELETE /api/examenes/{id} (Eliminar Examen con Auditoría)
    // ─────────────────────────────────────────────
    public function destroy(Request $request, string $id)
    {
        $usuario = $request->user();
        $examen = Examen::findOrFail($id);

        if (!$this->docenteTieneMateria($usuario, (int) $examen->id_asignatura)) {
            return response()->json([
                'message' => 'No tiene permisos para eliminar este examen.',
            ], 403);
        }

        if (!in_array($examen->estado, ['PROGRAMADO', 'CANCELADO'])) {
            // ── Registro de Auditoría: Intento fallido de eliminación ──
            AuditoriaService::registrar(
                $request->user()?->id_usuario,
                'ELIMINACION',
                'EXAMEN',
                $examen->id_examen,
                'FALLO',
                "Intento rechazado de eliminar examen '{$examen->nombre}' en estado '{$examen->estado}'. Solo se permite eliminar en PROGRAMADO o CANCELADO."
            );

            return response()->json([
                'message' => "No se puede eliminar un examen en estado \"{$examen->estado}\". Solo se permiten eliminar exámenes en estado PROGRAMADO o CANCELADO.",
            ], 409);
        }

        $nombreExamen = $examen->nombre;
        $estadoExamen = $examen->estado;
        $idExamen = $examen->id_examen;

        // Baja lógica: las asignaciones e ingresos se conservan como historial.
        $examen->delete();

        // ── Registro de Auditoría: Eliminación exitosa ──
        AuditoriaService::registrar(
            $request->user()?->id_usuario,
            'ELIMINACION',
            'EXAMEN',
            $idExamen,
            'EXITO',
            "Baja lógica exitosa del examen '{$nombreExamen}' (ID: {$idExamen}) que se encontraba en estado '{$estadoExamen}'. Se conservaron los registros históricos asociados."
        );

        return response()->json(['message' => 'Examen eliminado de la lista. Se conservaron los registros históricos asociados.']);
    }

    // ─────────────────────────────────────────────
    // GET /api/examenes/{id}/auditoria
    // Consulta del historial de auditoría de un examen específico
    // ─────────────────────────────────────────────
    public function auditoria(string $id)
    {
        $auditorias = Auditoria::with('usuario:id_usuario,username,nombre,apellido')
            ->where('entidad', 'EXAMEN')
            ->where('id_registro', $id)
            ->orderBy('fecha_hora', 'desc')
            ->get();

        return response()->json($auditorias);
    }
}
