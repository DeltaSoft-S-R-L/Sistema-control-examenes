<?php

namespace App\Http\Controllers\Api;

use App\Enums\CodigoErrorVerificacion;
use App\Http\Controllers\Controller;
use App\Models\Estudiante;
use App\Models\Examen;
use App\Models\Habilitacion;
use App\Models\Incidencia;
use App\Models\NormaExamen;
use App\Models\Usuario;
use App\Services\QrTokenService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class PerfilEstudianteController extends Controller
{
    /** Busca sin modificar datos el registro asociado a la cuenta autenticada. */
    private function resolverPerfilEstudiantil(Usuario $usuario): ?Estudiante
    {
        return Estudiante::with([
            'carrera.facultad',
            'asignaturas',
            'habilitaciones.examen.asignatura',
            'habilitaciones.examen.asignacionesAmbiente.ambiente',
            'habilitaciones.asignacionAmbiente.ambiente',
            'habilitaciones.reglasIndividuales',
            'incidencias',
            'normas',
        ])->where('id_usuario', $usuario->id_usuario)->first();
    }

    public function formatearExamenesConAjustes(Estudiante $estudiante): array
    {
        $habilitacionesValidas = $estudiante->habilitaciones
            ->filter(fn (Habilitacion $habilitacion) => $habilitacion->examen !== null && !$habilitacion->examen->trashed());

        $zonaHoraria = (string) config('app.exam_timezone', 'America/La_Paz');
        $ahora = Carbon::now($zonaHoraria);
        $examenesFormateados = [];

        foreach ($habilitacionesValidas as $hab) {
            $examen = $hab->examen;
            $duracion = (int) ($examen->duracion_minutos ?? 90);
            $fechaStr = $examen->fecha ? $examen->fecha->format('Y-m-d') : null;
            $horaInicioStr = $examen->hora_inicio ? substr((string) $examen->hora_inicio, 0, 5) : null;
            $horaFinStr = null;
            $inicioCarbon = null;
            $finCarbon = null;
            $categoria = 'PROXIMO';

            if ($fechaStr && $horaInicioStr) {
                try {
                    $inicioCarbon = Carbon::parse("{$fechaStr} {$horaInicioStr}", $zonaHoraria);
                    $finCarbon = (clone $inicioCarbon)->addMinutes($duracion);
                    $horaFinStr = $finCarbon->format('H:i');

                    $estadoUpper = strtoupper((string) $examen->estado);
                    if (in_array($estadoUpper, ['FINALIZADO', 'CERRADO', 'CONCLUIDO']) || $ahora->gt($finCarbon)) {
                        $categoria = 'ANTERIOR';
                    } elseif (in_array($estadoUpper, ['EN_PROCESO', 'ACTIVO', 'EN_CURSO', 'INICIADO']) || ($ahora->gte($inicioCarbon) && $ahora->lte($finCarbon))) {
                        $categoria = 'ACTIVO';
                    } else {
                        $categoria = 'PROXIMO';
                    }
                } catch (\Throwable $e) {
                    $categoria = 'PROXIMO';
                }
            }

            // Ambiente asignado o ambientes del examen
            $ambienteData = null;
            if ($hab->asignacionAmbiente && $hab->asignacionAmbiente->ambiente) {
                $amb = $hab->asignacionAmbiente->ambiente;
                $ambienteData = [
                    'id_ambiente' => $amb->id_ambiente,
                    'nombre' => $amb->nombre,
                    'codigo' => $amb->codigo,
                    'ubicacion' => $amb->ubicacion ?? null,
                    'capacidad' => $amb->capacidad ?? null,
                    'asignado_individual' => true,
                ];
            } else {
                $ambientesExamen = $examen->asignacionesAmbiente
                    ->map(fn ($asig) => $asig->ambiente?->nombre)
                    ->filter()
                    ->values()
                    ->all();

                if (!empty($ambientesExamen)) {
                    $ambienteData = [
                        'nombre' => implode(', ', $ambientesExamen),
                        'codigo' => null,
                        'asignado_individual' => false,
                    ];
                }
            }

            // Incidencias del estudiante en este examen
            $incidencias = Incidencia::where('id_estudiante', $estudiante->id_estudiante)
                ->where('id_examen', $examen->id_examen)
                ->orderBy('fecha_hora', 'desc')
                ->get()
                ->map(fn ($inc) => [
                    'id_incidencia' => $inc->id_incidencia,
                    'tipo' => $inc->tipo,
                    'descripcion' => $inc->descripcion,
                    'fecha_hora' => $inc->fecha_hora?->toIso8601String() ?? (string) $inc->fecha_hora,
                ])->values()->all();

            // Permisos excepcionales: normas particulares y reglas individuales
            $normasParticulares = NormaExamen::where('id_estudiante', $estudiante->id_estudiante)
                ->where('id_examen', $examen->id_examen)
                ->where('tipo', 'PARTICULAR')
                ->get()
                ->map(fn ($n) => [
                    'id' => 'norma_' . $n->id_norma_examen,
                    'id_norma' => $n->id_norma_examen,
                    'tipo' => 'NORMA_PARTICULAR',
                    'descripcion' => $n->descripcion,
                    'fecha' => $n->created_at?->toIso8601String(),
                ])->values()->all();

            $reglasIndiv = $hab->reglasIndividuales
                ->map(fn ($r) => [
                    'id' => 'regla_' . $r->id_regla_individual,
                    'id_regla' => $r->id_regla_individual,
                    'tipo' => 'REGLA_INDIVIDUAL',
                    'descripcion' => $r->descripcion,
                    'estado' => $r->estado,
                ])->values()->all();

            $permisosExcepcionales = array_merge($normasParticulares, $reglasIndiv);

            $examenesFormateados[] = [
                'id_examen' => $examen->id_examen,
                'nombre' => $examen->nombre,
                'asignatura' => $examen->asignatura?->nombre,
                'codigo_asignatura' => $examen->asignatura?->codigo,
                'fecha' => $fechaStr,
                'hora_inicio' => $horaInicioStr,
                'hora_fin_estimada' => $horaFinStr,
                'duracion_minutos' => $duracion,
                'estado' => $examen->estado,
                'categoria' => $categoria,
                'estado_habilitacion' => $hab->estado,
                'motivo_inhabilitacion' => $hab->motivo,
                'motivo_tipo' => $hab->motivo_tipo,
                'inhabilitado_at' => $hab->inhabilitado_at?->toIso8601String(),
                'ambiente' => $ambienteData,
                'ambientes' => $ambienteData ? [$ambienteData] : [],
                'incidencias' => $incidencias,
                'permisos_excepcionales' => $permisosExcepcionales,
                'inicio_carbon' => $inicioCarbon,
                'fin_carbon' => $finCarbon,
            ];
        }

        // Evaluar conflictos de traslape entre exámenes asignados al estudiante en la misma fecha
        for ($i = 0; $i < count($examenesFormateados); $i++) {
            $conflictos = [];
            $cur = $examenesFormateados[$i];

            for ($j = 0; $j < count($examenesFormateados); $j++) {
                if ($i === $j) continue;
                $otro = $examenesFormateados[$j];

                if ($cur['fecha'] && $otro['fecha'] && $cur['fecha'] === $otro['fecha']) {
                    if ($cur['inicio_carbon'] && $cur['fin_carbon'] && $otro['inicio_carbon'] && $otro['fin_carbon']) {
                        if ($cur['inicio_carbon']->lt($otro['fin_carbon']) && $cur['fin_carbon']->gt($otro['inicio_carbon'])) {
                            $conflictos[] = [
                                'id_examen' => $otro['id_examen'],
                                'nombre' => $otro['nombre'],
                                'asignatura' => $otro['asignatura'],
                                'horario' => "{$otro['hora_inicio']} - {$otro['hora_fin_estimada']}",
                                'tipo' => 'TRASLAPE_HORARIO',
                                'mensaje' => "Traslape con {$otro['nombre']} ({$otro['asignatura']})",
                            ];
                        }
                    }
                }
            }
            $examenesFormateados[$i]['tiene_conflicto'] = !empty($conflictos);
            $examenesFormateados[$i]['conflictos'] = $conflictos;
        }

        foreach ($examenesFormateados as &$ex) {
            unset($ex['inicio_carbon'], $ex['fin_carbon']);
        }
        unset($ex);

        return $examenesFormateados;
    }

    public function mostrar(Request $request): JsonResponse
    {
        $usuario = $request->user();
        $usuario?->loadMissing('rol');

        // Solo los estudiantes pueden consultar este perfil.
        if (!$usuario || strtoupper((string) $usuario->rol?->nombre) !== 'ESTUDIANTE') {
            return response()->json([
                'message' => 'No tienes permiso para consultar este perfil.',
            ], 403);
        }

        $estudiante = $this->resolverPerfilEstudiantil($usuario);

        if (!$estudiante) {
            return response()->json([
                'message' => 'No se encontró un perfil estudiantil asociado a tu cuenta.',
            ], 404);
        }

        return response()->json([
            'id_estudiante' => $estudiante->id_estudiante,
            'nombre' => $estudiante->nombre,
            'apellido' => $estudiante->apellido,
            'ci' => $estudiante->ci,
            'codigo_universitario' => $estudiante->codigo_universitario,
            'correo' => $estudiante->correo,
            'estado' => $estudiante->estado,
            'carrera' => $estudiante->carrera
                ? [
                    'codigo' => $estudiante->carrera->codigo,
                    'nombre' => $estudiante->carrera->nombre,
                    'facultad' => $estudiante->carrera->facultad?->nombre,
                ]
                : null,
            'asignaturas' => $estudiante->asignaturas->map(fn ($asignatura) => [
                'codigo' => $asignatura->codigo,
                'nombre' => $asignatura->nombre,
            ])->values(),
            'examenes' => $this->formatearExamenesConAjustes($estudiante),
        ]);
    }

    public function misExamenes(Request $request): JsonResponse
    {
        $usuario = $request->user();
        $usuario?->loadMissing('rol');

        if (!$usuario || strtoupper((string) $usuario->rol?->nombre) !== 'ESTUDIANTE') {
            return response()->json([
                'message' => 'No tienes permiso para consultar estos exámenes.',
            ], 403);
        }

        $estudiante = $this->resolverPerfilEstudiantil($usuario);

        if (!$estudiante) {
            return response()->json([
                'message' => 'No se encontró un perfil estudiantil asociado a tu cuenta.',
            ], 404);
        }

        $examenes = $this->formatearExamenesConAjustes($estudiante);

        $activos = array_values(array_filter($examenes, fn ($e) => $e['categoria'] === 'ACTIVO'));
        $proximos = array_values(array_filter($examenes, fn ($e) => $e['categoria'] === 'PROXIMO'));
        $anteriores = array_values(array_filter($examenes, fn ($e) => $e['categoria'] === 'ANTERIOR'));

        return response()->json([
            'examenes' => $examenes,
            'clasificacion' => [
                'activos' => $activos,
                'proximos' => $proximos,
                'anteriores' => $anteriores,
            ],
            'resumen' => [
                'total' => count($examenes),
                'activos' => count($activos),
                'proximos' => count($proximos),
                'anteriores' => count($anteriores),
                'con_conflicto' => count(array_filter($examenes, fn ($e) => !empty($e['tiene_conflicto']))),
            ],
        ]);
    }

    public function detalleExamen(Request $request, int|string $id): JsonResponse
    {
        $usuario = $request->user();
        $usuario?->loadMissing('rol');

        if (!$usuario || strtoupper((string) $usuario->rol?->nombre) !== 'ESTUDIANTE') {
            return response()->json([
                'message' => 'No tienes permiso para consultar este examen.',
            ], 403);
        }

        $estudiante = $this->resolverPerfilEstudiantil($usuario);

        if (!$estudiante) {
            return response()->json([
                'message' => 'No se encontró un perfil estudiantil asociado a tu cuenta.',
            ], 404);
        }

        $examenes = $this->formatearExamenesConAjustes($estudiante);
        $examen = collect($examenes)->firstWhere('id_examen', (int) $id);

        if (!$examen) {
            return response()->json([
                'message' => 'No estás asignado o no tienes acceso a este examen.',
            ], 404);
        }

        return response()->json([
            'examen' => $examen,
        ]);
    }

    public function generarQr(Request $request, QrTokenService $qrTokenService): JsonResponse
    {
        $usuario = $request->user();

        $usuario?->loadMissing('rol');

        if (!$usuario || strtoupper((string) $usuario->rol?->nombre) !== 'ESTUDIANTE') {
            return response()->json([
                'message' => 'No tienes permiso para generar este código QR.',
            ], 403);
        }

        $estudiante = $this->resolverPerfilEstudiantil($usuario);

        if (!$estudiante) {
            return response()->json([
                'message' => 'No se encontró un perfil estudiantil asociado a tu cuenta.',
            ], 404);
        }

        if (!$estudiante->tieneFotoValida()) {
            return response()->json([
                'code' => 'FOTO_OBLIGATORIA',
                'message' => 'Debes registrar una fotografía válida para acceder a tu código QR.',
            ], 409);
        }

        $examenId = $request->query('examen_id');
        $examenIdValidado = is_scalar($examenId)
            ? filter_var($examenId, FILTER_VALIDATE_INT)
            : false;
        if ($examenIdValidado === false || $examenIdValidado < 1) {
            return response()->json([
                'message' => 'El campo examen_id es obligatorio y debe ser numérico.',
                'code' => CodigoErrorVerificacion::VALIDACION_FALLIDA->value,
                'error' => CodigoErrorVerificacion::VALIDACION_FALLIDA->value,
            ], 422);
        }

        $examen = Examen::find($examenIdValidado);
        if (!$examen) {
            return response()->json([
                'message' => 'Examen no encontrado.',
                'code' => CodigoErrorVerificacion::EXAMEN_NO_ENCONTRADO->value,
                'error' => CodigoErrorVerificacion::EXAMEN_NO_ENCONTRADO->value,
            ], 404);
        }

        $habilitacion = Habilitacion::where('id_estudiante', $estudiante->id_estudiante)
            ->where('id_examen', $examen->id_examen)
            ->first();

        if (!$habilitacion) {
            return response()->json([
                'message' => 'El estudiante no está asociado a este examen.',
                'code' => CodigoErrorVerificacion::NO_ASOCIADO->value,
                'error' => CodigoErrorVerificacion::NO_ASOCIADO->value,
            ], 422);
        }

        $estadoHabilitacion = strtoupper(trim((string) $habilitacion->estado));
        if ($estadoHabilitacion !== 'HABILITADO') {
            $motivo = $habilitacion->motivo
                ?: ($estadoHabilitacion === 'EXPULSADO'
                    ? 'El estudiante fue expulsado de este examen.'
                    : 'El estudiante no se encuentra habilitado para este examen.');

            return response()->json([
                'message' => $motivo,
                'code' => CodigoErrorVerificacion::NO_HABILITADO->value,
                'error' => CodigoErrorVerificacion::NO_HABILITADO->value,
                'estado_habilitacion' => $habilitacion->estado,
                'motivo' => $motivo,
            ], 403);
        }

        // Generar el token versionado compatible con el validador oficial.
        $token = $qrTokenService->generar($estudiante);

        return response()->json([
            'token' => $token,
            'qr_svg' => $qrTokenService->generarSvgPorToken($token),
        ]);
    }
}

