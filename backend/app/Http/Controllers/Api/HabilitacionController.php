<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreHabilitacionRequest;
use App\Models\Habilitacion;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use App\Http\Requests\StoreHabilitacionMasivaRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use App\Http\Resources\MotivoInhabilitacionResource;
use App\Models\Examen;
use App\Services\AuditService;
use App\Services\ControladorAccesoService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class HabilitacionController extends Controller
{
    private const MOTIVO_DETALLE_POR_DEFECTO = 'Motivo no especificado.';

    public function sincronizarOffline(Request $request, ControladorAccesoService $controladorAcceso)
    {
        $datos = $request->validate([
            'decisiones' => ['required', 'array', 'min:1', 'max:500'],
            'decisiones.*.client_id' => ['required', 'uuid'],
            'decisiones.*.id_examen' => ['required', 'integer', 'exists:examen,id_examen'],
            'decisiones.*.id_estudiante' => ['required', 'integer', 'exists:estudiante,id_estudiante'],
            'decisiones.*.estado' => ['required', 'in:HABILITADO,NO_HABILITADO'],
            'decisiones.*.motivo_tipo' => ['nullable', 'in:ACADEMICO,MORA,DOCUMENTACION,OTRO'],
            'decisiones.*.motivo_detalle' => ['nullable', 'string', 'max:500'],
            'decisiones.*.creada_en' => ['required', 'date'],
        ]);

        $usuario = $request->user();
        $esDocente = $usuario->rolCanonico() === 'DOCENTE';
        $decisiones = collect($datos['decisiones']);
        $grupos = $decisiones->groupBy(fn ($decision) => $decision['id_examen'].'-'.$decision['id_estudiante']);
        $resultados = [];

        foreach ($grupos as $grupo) {
            $decision = $grupo->firstWhere('estado', 'NO_HABILITADO') ?? $grupo->last();
            $idExamen = (int) $decision['id_examen'];
            $idEstudiante = (int) $decision['id_estudiante'];

            try {
                abort_unless(
                    $esDocente
                        ? $this->puedeGestionarEstudiante($usuario, $idExamen, $idEstudiante)
                        : $controladorAcceso->puedeAccederExamen((int) $usuario->id_usuario, $idExamen),
                    403,
                    'No tiene acceso a este estudiante o examen.'
                );

                $resultado = DB::transaction(function () use ($decision, $idExamen, $idEstudiante, $usuario, $esDocente, $controladorAcceso) {
                    $examen = Examen::findOrFail($idExamen);
                    $inicio = $this->inicioExamen($examen);
                    $fechaDecision = Carbon::parse($decision['creada_en']);
                    $fin = $inicio->copy()->addMinutes($examen->duracion_minutos);
                    abort_if($fechaDecision->gte($fin), 409, 'La decisión fue registrada después del horario del examen.');

                    $habilitacion = Habilitacion::where('id_examen', $idExamen)
                        ->where('id_estudiante', $idEstudiante)
                        ->lockForUpdate()
                        ->first();

                    if (!$esDocente) {
                        abort_unless(
                            $habilitacion && $controladorAcceso->puedeAccederAmbiente(
                                (int) $usuario->id_usuario,
                                $idExamen,
                                (int) $habilitacion->id_asignacion_ambiente
                            ),
                            403,
                            'El estudiante no pertenece a un ambiente asignado al personal de control.'
                        );
                    }

                    if ($decision['estado'] === 'HABILITADO' && $habilitacion && $habilitacion->estado === 'NO_HABILITADO') {
                        return ['estado' => 'CONFLICTO', 'mensaje' => 'La inhabilitación existente tiene prioridad.'];
                    }

                    if ($esDocente && $decision['estado'] === 'HABILITADO' && !$habilitacion && $fechaDecision->gte($inicio)) {
                        abort_if($fechaDecision->gte($inicio), 409, 'No se permiten altas ordinarias durante el horario del examen.');
                    }

                    $valores = ['estado' => $decision['estado']];
                    if ($decision['estado'] === 'NO_HABILITADO') {
                        $valores += [
                            'motivo_tipo' => strtoupper($decision['motivo_tipo'] ?? 'OTRO'),
                            'motivo_detalle' => $decision['motivo_detalle'] ?? self::MOTIVO_DETALLE_POR_DEFECTO,
                            'inhabilitado_por' => $usuario->id_usuario,
                            'inhabilitado_at' => $fechaDecision,
                        ];
                    } else {
                        $valores += ['motivo_tipo' => null, 'motivo_detalle' => null, 'inhabilitado_por' => null, 'inhabilitado_at' => null];
                    }

                    if ($habilitacion) $habilitacion->update($valores);
                    else Habilitacion::create($valores + ['id_examen' => $idExamen, 'id_estudiante' => $idEstudiante]);

                    return ['estado' => 'SINCRONIZADO'];
                });

                foreach ($grupo as $accion) $resultados[] = ['client_id' => $accion['client_id'], ...$resultado];
            } catch (\Throwable $error) {
                $codigo = method_exists($error, 'getStatusCode') ? $error->getStatusCode() : 422;
                foreach ($grupo as $accion) $resultados[] = ['client_id' => $accion['client_id'], 'estado' => 'ERROR', 'mensaje' => $error->getMessage(), 'codigo' => $codigo];
            }
        }

        return response()->json(['resultados' => $resultados]);
    }

    public function index(Request $request)
    {
        $datos = $request->validate([
            'id_examen' => ['required', 'integer', 'exists:examen,id_examen'],
            'estado' => ['nullable', 'string', 'in:HABILITADO,NO_HABILITADO'],
        ]);
        $usuario = $request->user();
        $idExamen = (int) $datos['id_examen'];
        $esDocente = $usuario->rolCanonico() === 'DOCENTE';
        $controladorAcceso = app(ControladorAccesoService::class);
        $examen = $esDocente
            ? Examen::query()->deDocente($usuario)->find($idExamen)
            : ( $controladorAcceso->puedeAccederExamen((int) $usuario->id_usuario, $idExamen) ? Examen::find($idExamen) : null );

        if (!$examen) {
            return response()->json(['message' => 'No tiene permisos para consultar las habilitaciones de este examen.'], 403);
        }

        $query = Habilitacion::with([
            'estudiante.foto:id_foto,id_estudiante,estado_validacion',
            'estudiante.carrera',
            'examen',
            'asignacionAmbiente.ambiente',
        ])
            ->withExists([
                'ingreso as tiene_ingreso',
                'ingreso as tiene_expulsion' => fn ($ingreso) => $ingreso->has('expulsion'),
            ])
            ->where('id_examen', $idExamen)
            ->when(!$esDocente, function ($habilitaciones) use ($usuario, $idExamen, $controladorAcceso) {
                $asignaciones = $controladorAcceso->asignacionesAmbiente((int) $usuario->id_usuario, $idExamen);
                $habilitaciones->where(fn ($aulas) => $aulas->whereNull('id_asignacion_ambiente')
                    ->orWhereIn('id_asignacion_ambiente', $asignaciones));
            })
            ->when($esDocente, fn ($habilitaciones) => $habilitaciones->whereHas('estudiante', function ($estudiantes) use ($usuario) {
                $estudiantes->whereExists(function ($subquery) use ($usuario) {
                    $subquery->selectRaw('1')
                        ->from('docente_asignatura as da')
                        ->join('examen as ex', 'ex.id_asignatura', '=', 'da.id_asignatura')
                        ->whereColumn('ex.id_docente', 'da.id_usuario')
                        ->whereColumn('da.id_carrera', 'estudiante.id_carrera')
                        ->whereColumn('ex.id_examen', 'habilitacion.id_examen')
                        ->where('da.id_usuario', $usuario->id_usuario);
                });
            }));

        if (!empty($datos['estado'])) {
            $query->where('estado', $datos['estado']);
        }

        $perPage = min(max($request->integer('per_page', 20), 1), 1000);

        $examenIniciado = $examen->estado !== 'CANCELADO'
            && (in_array($examen->estado, ['EN_CURSO', 'FINALIZADO'], true)
                || now()->gte($this->inicioExamen($examen)));

        return response()->json($query->paginate($perPage)->through(
            function (Habilitacion $habilitacion) use ($examenIniciado) {
                $habilitacion->estado_asistencia = match (true) {
                    $habilitacion->tiene_expulsion || $habilitacion->estado === 'EXPULSADO' => 'EXPULSADO',
                    $habilitacion->tiene_ingreso => 'EN_SALA',
                    $examenIniciado && $habilitacion->estado === 'HABILITADO' => 'AUSENTE',
                    default => null,
                };

                return $habilitacion->makeHidden(['tiene_ingreso', 'tiene_expulsion']);
            }
        ));
    }

    public function distribuirAulas(Request $request, int $examen)
    {
        $usuario = $request->user();
        $confirmar = $request->isMethod('POST');
        $firma = $confirmar ? $request->validate(['firma' => ['required', 'string', 'size:64']])['firma'] : null;

        return DB::transaction(function () use ($usuario, $examen, $confirmar, $firma) {
            $examen = Examen::query()->deDocente($usuario)->whereKey($examen)->lockForUpdate()->first();
            abort_unless($examen, 403, 'No tiene permisos para distribuir estudiantes de este examen.');
            abort_if(in_array($examen->estado, ['CANCELADO', 'FINALIZADO'], true), 409, 'El examen ya no admite distribución.');

            $aulas = $examen->asignacionesAmbiente()->with('ambiente')
                ->orderBy('id_asignacion_ambiente')->lockForUpdate()->get();
            abort_if($aulas->isEmpty(), 422, 'Asigne al menos un aula al examen.');

            $habilitaciones = $examen->habilitaciones()->with('estudiante')
                ->orderBy('id_habilitacion')->lockForUpdate()->get();
            abort_if(DB::table('ingreso')->where('id_examen', $examen->id_examen)->exists(),
                409, 'La distribución se debe realizar antes del primer ingreso.');

            $carreras = DB::table('docente_asignatura')
                ->where('id_usuario', $usuario->id_usuario)
                ->where('id_asignatura', $examen->id_asignatura)
                ->pluck('id_carrera');
            $pendientes = $habilitaciones->filter(fn (Habilitacion $hab) =>
                $hab->id_asignacion_ambiente === null && $hab->estado === 'HABILITADO'
                && $hab->estudiante?->estado === 'ACTIVO'
                && $carreras->contains($hab->estudiante->id_carrera))
                ->sortBy(fn (Habilitacion $hab) => [
                    Str::lower(Str::ascii($hab->estudiante->apellido)),
                    Str::lower(Str::ascii($hab->estudiante->nombre)),
                    $hab->id_estudiante,
                ])->values();

            $ocupados = $habilitaciones->whereNotNull('id_asignacion_ambiente')->countBy('id_asignacion_ambiente');
            $offset = 0;
            $propuesta = $aulas->map(function ($aula) use ($pendientes, $ocupados, &$offset) {
                $id = $aula->id_asignacion_ambiente;
                $capacidad = (int) $aula->ambiente->capacidad;
                $asignados = $ocupados->get($id, 0);
                $estudiantes = $pendientes->slice($offset, max(0, $capacidad - $asignados));
                $offset += $estudiantes->count();

                return [
                    'id_asignacion_ambiente' => $id,
                    'aula' => $aula->ambiente->nombre,
                    'capacidad' => $capacidad,
                    'asignados' => $asignados,
                    'estudiantes' => $estudiantes->map(fn (Habilitacion $hab) => [
                        'id_habilitacion' => $hab->id_habilitacion,
                        'nombre' => trim($hab->estudiante->apellido.' '.$hab->estudiante->nombre),
                    ])->values()->all(),
                ];
            });
            $faltantes = $pendientes->count() - $offset;
            $firmaActual = hash('sha256', $propuesta->toJson());
            if (!$confirmar) {
                return response()->json(['aulas' => $propuesta, 'faltantes' => $faltantes, 'total' => $offset, 'firma' => $firmaActual]);
            }

            abort_if($faltantes > 0, 422, 'No hay cupos suficientes para todos los estudiantes pendientes.');
            abort_unless(hash_equals($firmaActual, $firma), 409, 'La lista o los cupos cambiaron. Vuelva a generar la propuesta.');

            foreach ($propuesta as $aula) {
                $ids = array_column($aula['estudiantes'], 'id_habilitacion');
                if ($ids !== []) {
                    $examen->habilitaciones()->whereKey($ids)->whereNull('id_asignacion_ambiente')
                        ->update(['id_asignacion_ambiente' => $aula['id_asignacion_ambiente']]);
                }
            }

            return response()->json(['message' => 'Distribución guardada.', 'asignados' => $offset]);
        });
    }

    public function store(StoreHabilitacionRequest $request)
    {
        $data = $request->validated();
        $data['estado'] = strtoupper($data['estado'] ?? 'HABILITADO');

        if (!$this->puedeGestionarEstudiante($request->user(), (int) $data['id_examen'], (int) $data['id_estudiante'], requierePadron: true)) {
            return response()->json([
                'message' => 'No puede habilitar estudiantes fuera de sus materias y carreras asignadas.',
            ], 403);
        }

        $this->validarAltaOrdinaria($request, (int) $data['id_examen'], $data['estado']);

        if ($data['estado'] === 'NO_HABILITADO') {
            $data['motivo_tipo'] = strtoupper($data['motivo_tipo'] ?? 'OTRO');
            $data['motivo_detalle'] ??= self::MOTIVO_DETALLE_POR_DEFECTO;
            $data['inhabilitado_por'] = auth()->id();
            $data['inhabilitado_at'] = now();
        } else {
            $data['motivo_tipo'] = null;
            $data['motivo_detalle'] = null;
            $data['inhabilitado_por'] = null;
            $data['inhabilitado_at'] = null;
        }

        try {
            $habilitacion = Habilitacion::create($data);
        } catch (QueryException $e) {
            if ($e->getCode() === '23505' || str_contains($e->getMessage(), 'unique') || str_contains($e->getMessage(), 'UNIQUE')) {
                return response()->json([
                    'message' => 'El estudiante ya se encuentra asignado a este examen.',
                    'errors'  => ['id_estudiante' => ['El estudiante ya se encuentra asignado a este examen.']],
                ], 422);
            }
            throw $e;
        }

        return response()->json($habilitacion->fresh()->load(['estudiante', 'examen']), 201);
    }

    public function storeMasiva(StoreHabilitacionMasivaRequest $request)
    {
        $data = $request->validated();

        foreach ($data['estudiantes'] as $idEstudiante) {
            if (!$this->puedeGestionarEstudiante($request->user(), (int) $data['id_examen'], (int) $idEstudiante, requierePadron: true)) {
                return response()->json([
                    'message' => 'La selección incluye estudiantes fuera de sus materias y carreras asignadas.',
                    'errors' => ['estudiantes' => ['Revise los estudiantes seleccionados.']],
                ], 403);
            }
        }

        $estado = strtoupper($data['estado'] ?? 'HABILITADO');
        $this->validarAltaOrdinaria($request, (int) $data['id_examen'], $estado);
        $motivo_tipo = null;
        $motivo_detalle = null;
        $inhabilitado_por = null;
        $inhabilitado_at = null;

        if ($estado === 'NO_HABILITADO') {
            $motivo_tipo = strtoupper($data['motivo_tipo'] ?? 'OTRO');
            $motivo_detalle = $data['motivo_detalle'] ?? self::MOTIVO_DETALLE_POR_DEFECTO;
            $inhabilitado_por = auth()->id();
            $inhabilitado_at = now();
        }

        try {
            $habilitaciones = DB::transaction(function () use ($data, $estado, $motivo_tipo, $motivo_detalle, $inhabilitado_por, $inhabilitado_at) {
                $registros = [];

                foreach ($data['estudiantes'] as $idEstudiante) {
                    $registros[] = Habilitacion::create([
                        'id_examen' => $data['id_examen'],
                        'id_estudiante' => $idEstudiante,
                        'estado' => $estado,
                        'motivo_tipo' => $motivo_tipo,
                        'motivo_detalle' => $motivo_detalle,
                        'inhabilitado_por' => $inhabilitado_por,
                        'inhabilitado_at' => $inhabilitado_at,
                    ]);
                }

                return $registros;
            });
        } catch (QueryException $e) {
            if ($e->getCode() === '23505') {
                throw ValidationException::withMessages([
                    'estudiantes' => ['Uno o más estudiantes ya están asignados a este examen.'],
                ]);
            }
            throw $e;
        }

        return response()->json([
            'message' => 'Habilitación masiva realizada correctamente.',
            'total' => count($habilitaciones),
            'habilitaciones' => collect($habilitaciones)->map(fn ($h) => $h->load(['estudiante', 'examen']))->values(),
        ], 201);
    }

    public function show(Request $request, string $id)
    {
        $habilitacion = Habilitacion::with([
            'estudiante',
            'examen',
            'reglasIndividuales',
        ])->findOrFail($id);

        abort_unless(
            $this->puedeGestionarEstudiante(
                $request->user(),
                (int) $habilitacion->id_examen,
                (int) $habilitacion->id_estudiante
            ),
            403,
            'No puede consultar habilitaciones fuera de sus materias y carreras asignadas.'
        );

        return response()->json($habilitacion);
    }

    public function autorizarExcepcion(Request $request, string $id)
    {
        $data = $request->validate(['motivo' => ['required', 'string', 'max:500']]);

        $habilitacion = DB::transaction(function () use ($request, $id, $data) {
            $habilitacion = Habilitacion::lockForUpdate()->findOrFail($id);
            abort_unless($this->puedeGestionarEstudiante(
                $request->user(), $habilitacion->id_examen, $habilitacion->id_estudiante
            ), 403, 'No puede autorizar estudiantes fuera de sus materias y carreras asignadas.');

            $examen = Examen::findOrFail($habilitacion->id_examen);
            $fin = $this->inicioExamen($examen)->addMinutes($examen->duracion_minutos);
            abort_if(
                !in_array(strtoupper($examen->estado), ['PROGRAMADO', 'EN_CURSO'], true) || now()->gte($fin),
                409,
                'El examen debe estar programado o en curso y dentro del horario permitido.'
            );
            abort_if(
                strtoupper($habilitacion->estado) !== 'NO_HABILITADO' || $habilitacion->ingreso()->exists(),
                409,
                'Solo se puede autorizar a un estudiante asociado, inhabilitado y sin ingreso previo.'
            );

            $habilitacion->update([
                'estado' => 'HABILITADO',
                'motivo_tipo' => null,
                'motivo_detalle' => null,
                'inhabilitado_por' => null,
                'inhabilitado_at' => null,
            ]);

            AuditService::registrarAtomico('AUTORIZACION_EXCEPCIONAL', 'habilitacion', $id, [
                'id_examen' => $habilitacion->id_examen,
                'id_estudiante' => $habilitacion->id_estudiante,
                'motivo' => $data['motivo'],
                'estado_anterior' => 'NO_HABILITADO',
                'estado_nuevo' => 'HABILITADO',
            ], $request->user()->id_usuario);

            return $habilitacion;
        });

        return response()->json($habilitacion);
    }

    public function update(Request $request, string $id)
    {
        $habilitacion = Habilitacion::findOrFail($id);
        $usuario = $request->user();
        $usuario->loadMissing('rol');
        $rol = $usuario->rolCanonico();

        // Retrocompatibilidad frontend
        if ($request->has('motivo') && !$request->has('motivo_detalle')) {
            $request->merge(['motivo_detalle' => $request->input('motivo')]);
        }

        $data = $request->validate([
            'estado' => 'sometimes|required|string|in:HABILITADO,NO_HABILITADO,habilitado,no_habilitado',
            'motivo_tipo' => 'nullable|string|in:ACADEMICO,MORA,DOCUMENTACION,OTRO,academico,mora,documentacion,otro',
            'motivo_detalle' => 'nullable|string|max:500',
        ], [
            'estado.in' => 'El estado debe ser HABILITADO o NO_HABILITADO.',
            'motivo_tipo.in' => 'El tipo de motivo no es válido.',
            'motivo_detalle.max' => 'El motivo no puede superar los 500 caracteres.',
        ]);

        if ($rol !== 'DOCENTE'
            || !$this->puedeGestionarEstudiante($usuario, (int) $habilitacion->id_examen, (int) $habilitacion->id_estudiante)) {
            return response()->json([
                'message' => 'No puede modificar habilitaciones fuera de sus materias y carreras asignadas.',
            ], 403);
        }

        if (isset($data['estado'])) {
            $data['estado'] = strtoupper($data['estado']);
        }
        
        $estadoActual = $data['estado'] ?? $habilitacion->estado;

        if ($estadoActual === 'NO_HABILITADO') {
            $data['motivo_tipo'] = strtoupper($data['motivo_tipo'] ?? $habilitacion->motivo_tipo ?? 'OTRO');
            $data['motivo_detalle'] ??= $habilitacion->motivo_detalle ?? self::MOTIVO_DETALLE_POR_DEFECTO;
            // Solo registrar quién y cuándo si apenas lo estamos inhabilitando
            if ($habilitacion->estado !== 'NO_HABILITADO') {
                $data['inhabilitado_por'] = auth()->id();
                $data['inhabilitado_at'] = now();
            }
        } else {
            // Si el nuevo estado es HABILITADO, limpiamos todo
            $data['motivo_tipo'] = null;
            $data['motivo_detalle'] = null;
            $data['inhabilitado_por'] = null;
            $data['inhabilitado_at'] = null;
        }

        $habilitacion = DB::transaction(function () use ($habilitacion, $data, $rol) {
            $habilitacion = Habilitacion::lockForUpdate()->findOrFail($habilitacion->getKey());
            abort_if($habilitacion->estado === 'EXPULSADO', 409, 'El estudiante fue expulsado de este examen.');
            abort_if(
                $rol === 'DOCENTE' && ($data['estado'] ?? null) === 'HABILITADO'
                    && strtoupper($habilitacion->estado) !== 'HABILITADO',
                409,
                'Use la autorización excepcional para habilitar nuevamente al estudiante.'
            );
            $habilitacion->update($data);

            return $habilitacion->fresh();
        });

        return response()->json($habilitacion);
    }

    public function destroy(Request $request, string $id)
    {
        $habilitacion = Habilitacion::findOrFail($id);
        abort_unless($this->puedeGestionarEstudiante(
            $request->user(), (int) $habilitacion->id_examen, (int) $habilitacion->id_estudiante
        ), 403);
        $habilitacion->delete();
        return response()->json(['message' => 'Habilitación eliminada.']);
    }

    private function validarAltaOrdinaria(Request $request, int $idExamen, string $estado): void
    {
        if ($estado !== 'HABILITADO' || strtoupper((string) $request->user()->rol?->nombre) !== 'DOCENTE') {
            return;
        }

        $examen = Examen::findOrFail($idExamen);
        $inicio = $this->inicioExamen($examen);
        $ahora = now();
        $enHorario = $ahora->gte($inicio) && $ahora->lt($inicio->copy()->addMinutes($examen->duracion_minutos));
        abort_if(
            strtoupper($examen->estado) === 'EN_CURSO'
                || (strtoupper($examen->estado) === 'PROGRAMADO' && $enHorario),
            409,
            'Durante el examen solo puede habilitar estudiantes ya asociados mediante autorización excepcional.'
        );
    }

    private function inicioExamen(Examen $examen): Carbon
    {
        return Carbon::parse(
            $examen->fecha->toDateString().' '.$examen->hora_inicio,
            config('app.exam_timezone', 'America/La_Paz')
        );
    }

    /**
     * El docente solo gestiona habilitaciones de estudiantes cuya carrera
     * está vinculada a la materia del examen que tiene asignada.
     */
    private function puedeGestionarEstudiante($usuario, int $idExamen, int $idEstudiante, bool $requierePadron = false): bool
    {
        if (!$usuario) {
            return false;
        }

        $usuario->loadMissing('rol');
        $rol = $usuario->rolCanonico();

        if ($rol !== 'DOCENTE') {
            return false;
        }

        return DB::table('docente_asignatura as da')
            ->join('examen as ex', 'ex.id_asignatura', '=', 'da.id_asignatura')
            ->whereColumn('ex.id_docente', 'da.id_usuario')
            ->join('estudiante as e', 'e.id_carrera', '=', 'da.id_carrera')
            ->where('da.id_usuario', $usuario->id_usuario)
            ->where('ex.id_examen', $idExamen)
            ->where('e.id_estudiante', $idEstudiante)
            ->when($requierePadron, fn ($query) => $query->whereExists(function ($padron) {
                $padron->selectRaw('1')->from('padron_docente as pd')
                    ->whereColumn('pd.id_docente', 'da.id_usuario')
                    ->whereColumn('pd.id_asignatura', 'da.id_asignatura')
                    ->whereColumn('pd.id_estudiante', 'e.id_estudiante');
            }))
            ->exists();
    }

    /**
     * Consulta el estado y motivo de inhabilitación de un estudiante en un examen (HAB-02).
     * Resuelve en exactamente 1 sola consulta SQL incluyendo los datos del usuario que inhabilitó.
     */
    public function consultarMotivo(
        Request $request,
        string $examen,
        string $estudiante,
        ControladorAccesoService $controladorAcceso
    ): \Illuminate\Http\JsonResponse
    {
        $usuario = $request->user();
        if ($usuario?->rolCanonico() === 'DOCENTE'
            && !$this->puedeGestionarEstudiante($usuario, (int) $examen, (int) $estudiante)) {
            return response()->json(['message' => 'No tiene acceso a este examen o estudiante.'], 403);
        }

        $esControlador = $usuario?->rolCanonico() === 'CONTROL_INGRESO';
        if ($esControlador && !$controladorAcceso->puedeAccederExamen((int) $usuario->id_usuario, (int) $examen)) {
            return response()->json(['message' => 'No tiene asignado este examen.'], 403);
        }

        $habilitacion = Habilitacion::query()
            ->select([
                'habilitacion.*',
                'usuario.nombre as inhabilitador_nombre',
                'usuario.apellido as inhabilitador_apellido',
            ])
            ->leftJoin('usuario', 'habilitacion.inhabilitado_por', '=', 'usuario.id_usuario')
            ->where('habilitacion.id_examen', $examen)
            ->where('habilitacion.id_estudiante', $estudiante)
            ->first();

        if (! $habilitacion) {
            return response()->json([
                'message' => 'El estudiante no se encuentra registrado en este examen.',
            ], 404);
        }

        if ($esControlador
            && !$controladorAcceso->puedeAccederAmbiente(
                (int) $usuario->id_usuario,
                (int) $habilitacion->id_examen,
                (int) $habilitacion->id_asignacion_ambiente
            )) {
            return response()->json(['message' => 'No tiene permisos para consultar al estudiante en este ambiente.'], 403);
        }

        $estaHabilitado = strtoupper((string) $habilitacion->estado) === 'HABILITADO';

        if ($estaHabilitado) {
            return response()->json([
                'id_habilitacion'  => $habilitacion->id_habilitacion,
                'id_examen'        => $habilitacion->id_examen,
                'id_estudiante'    => $habilitacion->id_estudiante,
                'estado'           => 'HABILITADO',
                'habilitado'       => true,
                'motivo'           => null,
                'motivo_tipo'      => null,
                'motivo_etiqueta'  => null,
                'motivo_detalle'   => null,
                'inhabilitado_por' => null,
                'inhabilitado_at'  => null,
            ], 200);
        }

        $motivoData = (new MotivoInhabilitacionResource($habilitacion))->resolve();

        return response()->json([
            'id_habilitacion'  => $habilitacion->id_habilitacion,
            'id_examen'        => $habilitacion->id_examen,
            'id_estudiante'    => $habilitacion->id_estudiante,
            'estado'           => 'NO_HABILITADO',
            'habilitado'       => false,
            'motivo'           => $motivoData,
            'motivo_tipo'      => $motivoData['tipo'],
            'motivo_etiqueta'  => $motivoData['etiqueta'],
            'motivo_detalle'   => $motivoData['detalle'],
            'inhabilitado_por' => $motivoData['inhabilitado_por'],
            'inhabilitado_at'  => $motivoData['inhabilitado_at'],
        ], 200);
    }

}
