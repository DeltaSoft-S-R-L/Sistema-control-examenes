<?php

namespace App\Http\Controllers\Api;

use App\Enums\AccionAuditoria;
use App\Enums\CodigoErrorVerificacion;
use App\Enums\MotivoExpulsion;
use App\Exceptions\EstudianteNoAsociadoException;
use App\Exceptions\Qr\InvalidSignatureException;
use App\Exceptions\Qr\TokenMalformedException;
use App\Exceptions\Qr\UnsupportedVersionException;
use App\Http\Controllers\Controller;
use App\Http\Resources\VerificacionResource;
use App\Models\AsignacionAmbiente;
use App\Models\Estudiante;
use App\Models\Examen;
use App\Models\Habilitacion;
use App\Models\Ingreso;
use App\Models\AuditLog;
use App\Services\AmbienteValidacionService;
use App\Services\AuditService;
use App\Services\SuplantacionService;
use App\Services\HabilitacionService;
use App\Services\ControladorAccesoService;
use App\Services\PertenenciaExamenService;
use App\Services\QrTokenService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class VerificacionController extends Controller
{
    /**
     * Helper resiliente para registrar auditoría sin tumbar la verificación.
     */
    private function auditar(AuditService $auditService, array $datos): void
    {
        try {
            $auditService->registrarVerificacion($datos);
        } catch (\Throwable $e) {
            Log::error('Error al registrar auditoría de verificación: ' . $e->getMessage(), [
                'datos'     => $datos,
                'exception' => $e,
            ]);
        }
    }

    /**
     * Verificar identidad mediante QR.
     * POST /api/verificaciones/qr
     */
    public function verificarPorQr(
        Request $request,
        QrTokenService $qrTokenService,
        AuditService $auditService,
        PertenenciaExamenService $pertenenciaService,
        ControladorAccesoService $controladorAcceso
    ): JsonResponse {
        $examenId = $request->input('examen_id');
        $token = $request->input('token');

        if ($examenId === null || $examenId === '' || !is_numeric($examenId)) {
            $this->auditar($auditService, [
                'metodo'            => 'QR',
                'examen_id'         => null,
                'estudiante_id'     => null,
                'resultado'         => CodigoErrorVerificacion::VALIDACION_FALLIDA->value,
                'valor_enmascarado' => AuditService::enmascararValor(is_string($token) ? $token : null),
            ]);

            return response()->json([
                'message' => 'El campo examen_id es obligatorio y debe ser numérico.',
                'code'    => CodigoErrorVerificacion::VALIDACION_FALLIDA->value,
                'error'   => CodigoErrorVerificacion::VALIDACION_FALLIDA->value,
            ], 422);
        }

        $rechazoAcceso = $this->respuestaSiControladorNoAsignado($request, (int) $examenId, $controladorAcceso);
        if ($rechazoAcceso) {
            return $rechazoAcceso;
        }

        if ($token === null || $token === '' || !is_string($token)) {
            $this->auditar($auditService, [
                'metodo'            => 'QR',
                'examen_id'         => (int) $examenId,
                'estudiante_id'     => null,
                'resultado'         => CodigoErrorVerificacion::QR_INVALIDO->value,
                'valor_enmascarado' => AuditService::enmascararValor((string) $token),
            ]);

            return response()->json([
                'message' => 'El código QR proporcionado es inválido o ha sido alterado.',
                'code'    => CodigoErrorVerificacion::QR_INVALIDO->value,
                'error'   => CodigoErrorVerificacion::QR_INVALIDO->value,
            ], 422);
        }

        try {
            $idEstudiante = $qrTokenService->validar($token);
        } catch (TokenMalformedException | InvalidSignatureException | UnsupportedVersionException $e) {
            $this->auditar($auditService, [
                'metodo'            => 'QR',
                'examen_id'         => (int) $examenId,
                'estudiante_id'     => null,
                'resultado'         => CodigoErrorVerificacion::QR_INVALIDO->value,
                'valor_enmascarado' => AuditService::enmascararValor($token),
            ]);

            return response()->json([
                'message' => 'El código QR proporcionado es inválido o ha sido alterado.',
                'code'    => CodigoErrorVerificacion::QR_INVALIDO->value,
                'error'   => CodigoErrorVerificacion::QR_INVALIDO->value,
            ], 422);
        }

        $estudiante = Estudiante::with('foto')->find($idEstudiante);

        if (!$estudiante) {
            $this->auditar($auditService, [
                'metodo'            => 'QR',
                'examen_id'         => (int) $examenId,
                'estudiante_id'     => null,
                'resultado'         => CodigoErrorVerificacion::ESTUDIANTE_NO_ENCONTRADO->value,
                'valor_enmascarado' => AuditService::enmascararValor($token),
            ]);

            return response()->json([
                'message' => 'Estudiante no encontrado.',
                'code'    => CodigoErrorVerificacion::ESTUDIANTE_NO_ENCONTRADO->value,
                'error'   => CodigoErrorVerificacion::ESTUDIANTE_NO_ENCONTRADO->value,
            ], 404);
        }

        $examen = Examen::with('asignatura')->find((int) $examenId);

        if (!$examen) {
            $this->auditar($auditService, [
                'metodo'        => 'QR',
                'examen_id'     => (int) $examenId,
                'estudiante_id' => $estudiante->id_estudiante,
                'resultado'     => CodigoErrorVerificacion::EXAMEN_NO_ENCONTRADO->value,
            ]);

            return response()->json([
                'message' => 'Examen no encontrado.',
                'code'    => CodigoErrorVerificacion::EXAMEN_NO_ENCONTRADO->value,
                'error'   => CodigoErrorVerificacion::EXAMEN_NO_ENCONTRADO->value,
            ], 404);
        }

        if ($request->user()?->rolCanonico() === 'DOCENTE'
            && (!$examen->accesiblePara($request->user())
                || !$this->docentePuedeVerificar($request, (int) $estudiante->id_estudiante, (int) $examen->id_asignatura))) {
            return response()->json([
                'message' => 'No puede verificar estudiantes fuera de sus materias y carreras asignadas.',
                'code' => 'DOCENTE_FUERA_DE_ALCANCE',
            ], 403);
        }

        try {
            $habilitacion = $pertenenciaService->verificarPertenencia(
                (int) $estudiante->id_estudiante,
                (int) $examen->id_examen
            );
        } catch (EstudianteNoAsociadoException $e) {
            return $this->rechazarExamenAjeno($request, $estudiante, $examen);
        }

        $rechazoSala = $this->respuestaSiEstudianteFueraDeSalaControl($request, $habilitacion);
        if ($rechazoSala) {
            return $rechazoSala;
        }

        $rechazoHabilitacion = $this->respuestaSiNoPuedeIngresar(
            $habilitacion,
            $estudiante,
            (int) $examenId,
            'QR',
            $auditService
        );
        if ($rechazoHabilitacion) {
            return $rechazoHabilitacion;
        }

        $rechazoFoto = $this->respuestaSiFotoNoValida(
            $estudiante,
            (int) $examenId,
            'QR',
            AuditService::enmascararValor($token),
            $auditService
        );
        if ($rechazoFoto) {
            return $rechazoFoto;
        }

        $this->auditar($auditService, [
            'metodo'        => 'QR',
            'examen_id'     => (int) $examenId,
            'estudiante_id' => $estudiante->id_estudiante,
            'resultado'     => 'EXITOSO',
        ]);

        $resource = new VerificacionResource('QR', $estudiante, $examen);

        return response()->json($resource->resolve(), 200);
    }

    /**
     * Verificar identidad mediante CI o código SIS.
     * POST /api/verificaciones/documento
     */
    public function verificarPorDocumento(
        Request $request,
        AuditService $auditService,
        PertenenciaExamenService $pertenenciaService,
        ControladorAccesoService $controladorAcceso
    ): JsonResponse {
        $rawTipo = $request->input('tipo');
        $tipo = is_string($rawTipo) ? strtoupper(trim($rawTipo)) : $rawTipo;

        $rawValor = $request->input('valor');
        $valor = is_string($rawValor)
            ? preg_replace('/\s+/', '', mb_strtoupper(trim($rawValor)))
            : $rawValor;

        $examenId = $request->input('examen_id');

        $validator = Validator::make([
            'tipo'      => $tipo,
            'valor'     => $valor,
            'examen_id' => $examenId,
        ], [
            'tipo'      => ['required', 'string', Rule::in(['CI', 'SIS'])],
            'valor'     => ['required', 'string', 'max:50'],
            'examen_id' => ['required', 'numeric'],
        ], [
            'tipo.required'      => 'El campo tipo es obligatorio.',
            'tipo.in'            => 'El tipo de documento debe ser CI o SIS.',
            'valor.required'     => 'El valor del documento es obligatorio.',
            'examen_id.required' => 'El campo examen_id es obligatorio y debe ser numérico.',
            'examen_id.numeric'  => 'El campo examen_id es obligatorio y debe ser numérico.',
        ]);

        if ($validator->fails()) {
            $metodoFallback = is_string($tipo) && in_array($tipo, ['CI', 'SIS'], true)
                ? $tipo
                : 'DOCUMENTO';

            $this->auditar($auditService, [
                'metodo'            => $metodoFallback,
                'examen_id'         => is_numeric($examenId) ? (int) $examenId : null,
                'estudiante_id'     => null,
                'resultado'         => CodigoErrorVerificacion::VALIDACION_FALLIDA->value,
                'valor_enmascarado' => AuditService::enmascararValor(is_string($rawValor) ? $rawValor : null),
            ]);

            return response()->json([
                'message' => $validator->errors()->first(),
                'code'    => CodigoErrorVerificacion::VALIDACION_FALLIDA->value,
                'error'   => CodigoErrorVerificacion::VALIDACION_FALLIDA->value,
                'errors'  => $validator->errors(),
            ], 422);
        }

        $rechazoAcceso = $this->respuestaSiControladorNoAsignado($request, (int) $examenId, $controladorAcceso);
        if ($rechazoAcceso) {
            return $rechazoAcceso;
        }

        $estudiante = Estudiante::with('foto')
            ->buscarPorDocumento($tipo, $valor)
            ->first();

        if (!$estudiante) {
            $this->auditar($auditService, [
                'metodo'            => $tipo,
                'examen_id'         => (int) $examenId,
                'estudiante_id'     => null,
                'resultado'         => CodigoErrorVerificacion::ESTUDIANTE_NO_ENCONTRADO->value,
                'valor_enmascarado' => AuditService::enmascararValor(
                    is_string($valor) ? $valor : (string) $rawValor
                ),
            ]);

            return response()->json([
                'message' => 'Estudiante no encontrado.',
                'code'    => CodigoErrorVerificacion::ESTUDIANTE_NO_ENCONTRADO->value,
                'error'   => CodigoErrorVerificacion::ESTUDIANTE_NO_ENCONTRADO->value,
            ], 404);
        }

        $examen = Examen::with('asignatura')->find((int) $examenId);

        if (!$examen) {
            $this->auditar($auditService, [
                'metodo'        => $tipo,
                'examen_id'     => (int) $examenId,
                'estudiante_id' => $estudiante->id_estudiante,
                'resultado'     => CodigoErrorVerificacion::EXAMEN_NO_ENCONTRADO->value,
            ]);

            return response()->json([
                'message' => 'Examen no encontrado.',
                'code'    => CodigoErrorVerificacion::EXAMEN_NO_ENCONTRADO->value,
                'error'   => CodigoErrorVerificacion::EXAMEN_NO_ENCONTRADO->value,
            ], 404);
        }

        if ($request->user()?->rolCanonico() === 'DOCENTE'
            && (!$examen->accesiblePara($request->user())
                || !$this->docentePuedeVerificar($request, (int) $estudiante->id_estudiante, (int) $examen->id_asignatura))) {
            return response()->json([
                'message' => 'No puede verificar estudiantes fuera de sus materias y carreras asignadas.',
                'code' => 'DOCENTE_FUERA_DE_ALCANCE',
            ], 403);
        }

        try {
            $habilitacion = $pertenenciaService->verificarPertenencia(
                (int) $estudiante->id_estudiante,
                (int) $examen->id_examen
            );
        } catch (EstudianteNoAsociadoException $e) {
            return $this->rechazarExamenAjeno($request, $estudiante, $examen);
        }

        $rechazoSala = $this->respuestaSiEstudianteFueraDeSalaControl($request, $habilitacion);
        if ($rechazoSala) {
            return $rechazoSala;
        }

        $rechazoHabilitacion = $this->respuestaSiNoPuedeIngresar(
            $habilitacion,
            $estudiante,
            (int) $examenId,
            $tipo,
            $auditService
        );
        if ($rechazoHabilitacion) {
            return $rechazoHabilitacion;
        }

        $rechazoFoto = $this->respuestaSiFotoNoValida(
            $estudiante,
            (int) $examenId,
            $tipo,
            AuditService::enmascararValor($valor),
            $auditService
        );
        if ($rechazoFoto) {
            return $rechazoFoto;
        }

        $this->auditar($auditService, [
            'metodo'        => $tipo,
            'examen_id'     => (int) $examenId,
            'estudiante_id' => $estudiante->id_estudiante,
            'resultado'     => 'EXITOSO',
        ]);

        $resource = new VerificacionResource($tipo, $estudiante, $examen);

        return response()->json($resource->resolve(), 200);
    }

    private function respuestaSiNoPuedeIngresar(
        Habilitacion $habilitacion,
        Estudiante $estudiante,
        int $idExamen,
        string $metodo,
        AuditService $auditService
    ): ?JsonResponse {
        $estado = strtoupper(trim((string) $habilitacion->estado));
        $ingresoPrevio = Ingreso::with(['asignacionAmbiente.ambiente', 'expulsion'])
            ->where('id_habilitacion', $habilitacion->id_habilitacion)
            ->first();

        if ($ingresoPrevio) {
            $this->auditar($auditService, [
                'metodo' => $metodo,
                'examen_id' => $idExamen,
                'estudiante_id' => $estudiante->id_estudiante,
                'resultado' => CodigoErrorVerificacion::REINGRESO_NO_PERMITIDO->value,
            ]);

            return response()->json([
                'message' => $estado === 'EXPULSADO'
                    ? 'El estudiante fue expulsado de este examen y no puede volver a ingresar.'
                    : 'El estudiante ya registró su ingreso a este examen.',
                'code' => CodigoErrorVerificacion::REINGRESO_NO_PERMITIDO->value,
                'error' => CodigoErrorVerificacion::REINGRESO_NO_PERMITIDO->value,
                'estado_habilitacion' => $estado,
                'estudiante' => VerificacionResource::datosEstudiante($estudiante),
                'ingreso_previo' => [
                    'fecha_hora' => $ingresoPrevio->fecha_hora?->toIso8601String(),
                    'ambiente' => $ingresoPrevio->asignacionAmbiente?->ambiente?->nombre,
                    'expulsion' => $ingresoPrevio->expulsion?->only(['motivo', 'fecha_hora']),
                ],
            ], 409);
        }

        if ($estado === 'HABILITADO') {
            return null;
        }

        $mensaje = $estado === 'EXPULSADO'
            ? 'El estudiante fue expulsado de este examen y no puede volver a ingresar.'
            : 'El estudiante no se encuentra habilitado para este examen.';
        $motivo = $habilitacion->motivo ?: $mensaje;

        $this->auditar($auditService, [
            'metodo' => $metodo,
            'examen_id' => $idExamen,
            'estudiante_id' => $estudiante->id_estudiante,
            'resultado' => CodigoErrorVerificacion::NO_HABILITADO->value,
        ]);

        return response()->json([
            'message' => $mensaje,
            'code' => CodigoErrorVerificacion::NO_HABILITADO->value,
            'error' => CodigoErrorVerificacion::NO_HABILITADO->value,
            'estado_habilitacion' => $habilitacion->estado,
            'motivo' => $motivo,
            'estudiante' => VerificacionResource::datosEstudiante($estudiante),
        ], 403);
    }

    private function respuestaSiFotoNoValida(
        Estudiante $estudiante,
        int $idExamen,
        string $metodo,
        string $valorEnmascarado,
        AuditService $auditService
    ): ?JsonResponse {
        if ($estudiante->tieneFotoValida()) {
            return null;
        }

        $this->auditar($auditService, [
            'metodo' => $metodo,
            'examen_id' => $idExamen,
            'estudiante_id' => $estudiante->id_estudiante,
            'resultado' => 'FOTO_OBLIGATORIA',
            'valor_enmascarado' => $valorEnmascarado,
        ]);

        return response()->json([
            'message' => 'El estudiante debe tener una fotografía válida y aprobada para ingresar al examen.',
            'code' => 'FOTO_OBLIGATORIA',
            'error' => 'FOTO_OBLIGATORIA',
        ], 409);
    }

    private function respuestaSiControladorNoAsignado(
        Request $request,
        int $idExamen,
        ControladorAccesoService $controladorAcceso
    ): ?JsonResponse {
        if ($request->user()?->rolCanonico() !== 'CONTROL_INGRESO') {
            return null;
        }

        $idAsignacionAmbiente = $request->input('id_asignacion_ambiente');
        if (!is_numeric($idAsignacionAmbiente)) {
            $asignaciones = $controladorAcceso->asignacionesAmbiente(
                (int) $request->user()->id_usuario,
                $idExamen
            )->pluck('id_asignacion_ambiente');
            if ($asignaciones->count() === 1) {
                $idAsignacionAmbiente = $asignaciones->first();
                $request->merge(['id_asignacion_ambiente' => $idAsignacionAmbiente]);
            }
        }
        if (!is_numeric($idAsignacionAmbiente)
            || !$controladorAcceso->puedeAccederAmbiente(
                (int) $request->user()->id_usuario,
                $idExamen,
                (int) $idAsignacionAmbiente
            )) {
            return response()->json([
                'message' => 'No tiene acceso a este examen o ambiente.',
                'code' => 'CONTROL_NO_ASIGNADO',
                'error' => 'CONTROL_NO_ASIGNADO',
            ], 403);
        }

        return null;
    }

    private function respuestaSiEstudianteFueraDeSalaControl(Request $request, Habilitacion $habilitacion): ?JsonResponse
    {
        if ($request->user()?->rolCanonico() !== 'CONTROL_INGRESO') {
            return null;
        }

        $idAsignacionAmbiente = $request->input('id_asignacion_ambiente');
        if (!is_numeric($idAsignacionAmbiente)
            || ($habilitacion->id_asignacion_ambiente !== null
                && (int) $habilitacion->id_asignacion_ambiente !== (int) $idAsignacionAmbiente)) {
            return response()->json([
                'message' => 'El estudiante no está asignado a un ambiente que usted controle.',
                'code' => 'CONTROL_NO_ASIGNADO',
                'error' => 'CONTROL_NO_ASIGNADO',
            ], 403);
        }

        return null;
    }

    private function docentePuedeVerificar(Request $request, int $idEstudiante, int $idAsignatura): bool
    {
        $usuario = $request->user();

        return DB::table('docente_asignatura as da')
            ->join('estudiante as e', 'e.id_carrera', '=', 'da.id_carrera')
            ->where('da.id_usuario', $usuario->id_usuario)
            ->where('da.id_asignatura', $idAsignatura)
            ->where('e.id_estudiante', $idEstudiante)
            ->exists();
    }

    private function rechazarExamenAjeno(Request $request, Estudiante $estudiante, Examen $examen): JsonResponse
    {
        $ambiente = $request->integer('id_asignacion_ambiente');
        $ambienteValido = AsignacionAmbiente::where('id_examen', $examen->id_examen)->whereKey($ambiente)->exists();

        return response()->json([
            ...HabilitacionService::rechazoPertenencia((int) $examen->id_examen),
            'estudiante' => VerificacionResource::datosEstudiante($estudiante),
            'confirmacion_suplantacion' => SuplantacionService::token(
                $request->user(),
                (int) $estudiante->id_estudiante,
                (int) $examen->id_examen,
                $ambienteValido ? $ambiente : null,
                CodigoErrorVerificacion::NO_ASOCIADO->value
            ),
        ], 422);
    }

    public function registrarSuplantacion(Request $request, ControladorAccesoService $controladorAcceso): JsonResponse
    {
        $datos = $request->validate([
            'confirmacion' => ['required', 'string', 'max:4096'],
            'descripcion' => ['required', 'string', 'max:500'],
        ]);
        $usuario = $request->user();
        $contexto = SuplantacionService::leer($datos['confirmacion'], $usuario);
        $examen = Examen::findOrFail($contexto['id_examen']);
        $request->merge(['id_asignacion_ambiente' => $contexto['id_asignacion_ambiente']]);
        $rechazo = $this->respuestaSiControladorNoAsignado($request, (int) $examen->id_examen, $controladorAcceso);
        if ($rechazo) {
            return $rechazo;
        }
        if ($usuario->rolCanonico() === 'DOCENTE') {
            abort_unless(
                $examen->accesiblePara($usuario) && $this->docentePuedeVerificar(
                    $request, $contexto['id_estudiante'], (int) $examen->id_asignatura
                ),
                403,
                'No tiene acceso a este examen o estudiante.'
            );
        }

        $registrada = DB::transaction(function () use ($contexto, $datos, $usuario) {
            $estudiante = Estudiante::query()->lockForUpdate()->findOrFail($contexto['id_estudiante']);
            $accion = AccionAuditoria::REGISTRO_SUPLANTACION_ESTUDIANTE;
            $yaRegistrada = AuditLog::query()->where('entidad', 'estudiante')
                ->where('accion', $accion->value)
                ->where('id_registro', (string) $estudiante->id_estudiante)
                ->whereJsonContains('informacion->id_examen', $contexto['id_examen'])
                ->exists();
            if ($yaRegistrada) {
                return false;
            }

            AuditService::registrarAtomico(
                accion: $accion,
                entidad: 'estudiante',
                idRegistro: $estudiante->id_estudiante,
                informacion: [
                    'id_estudiante' => $contexto['id_estudiante'],
                    'id_examen' => $contexto['id_examen'],
                    'id_asignacion_ambiente' => $contexto['id_asignacion_ambiente'],
                    'motivo_rechazo' => $contexto['motivo_rechazo'],
                    'motivo' => MotivoExpulsion::SUPLANTACION_IDENTIDAD->value,
                    'descripcion' => $datos['descripcion'],
                ],
                idUsuario: $usuario->id_usuario
            );

            return true;
        });

        return response()->json([
            'message' => $registrada ? 'Suplantación registrada.' : 'La suplantación ya estaba registrada.',
        ], $registrada ? 201 : 200);
    }

    /**
     * Verificar discrepancia de ambiente asignado vs actual del controlador de puerta.
     * POST /api/verificaciones/ambiente
     */
    public function verificarAmbiente(
        Request $request,
        AmbienteValidacionService $ambienteService,
        ControladorAccesoService $controladorAcceso
    ): JsonResponse {
        $validated = $request->validate([
            'id_examen'              => ['required', 'integer', 'exists:examen,id_examen'],
            'id_asignacion_ambiente' => ['required', 'integer', 'exists:asignacion_ambiente,id_asignacion_ambiente'],
            'id_habilitacion'        => ['nullable', 'integer', 'exists:habilitacion,id_habilitacion'],
            'id_estudiante'          => ['nullable', 'integer', 'exists:estudiante,id_estudiante'],
        ], [
            'id_examen.required'              => 'El campo id_examen es obligatorio.',
            'id_examen.exists'                => 'El examen especificado no existe.',
            'id_asignacion_ambiente.required' => 'La asignación de ambiente es obligatoria.',
            'id_asignacion_ambiente.exists'   => 'La asignación de ambiente especificada no existe.',
        ]);

        if (
            empty($validated['id_habilitacion'])
            && empty($validated['id_estudiante'])
        ) {
            return response()->json([
                'message' => 'Debe proporcionar id_habilitacion o id_estudiante.',
                'code'    => CodigoErrorVerificacion::DATOS_INSUFICIENTES->value,
                'error'   => CodigoErrorVerificacion::DATOS_INSUFICIENTES->value,
            ], 422);
        }

        $idUsuario = Auth::guard('sanctum')->id()
            ?? $request->user()?->id_usuario
            ?? $request->user()?->id;

        if (!$idUsuario) {
            return response()->json([
                'message' => 'No autenticado.',
            ], 401);
        }

        if ($request->user()?->rolCanonico() === 'CONTROL_INGRESO'
            && !$controladorAcceso->puedeAccederAmbiente(
                (int) $idUsuario,
                (int) $validated['id_examen'],
                (int) $validated['id_asignacion_ambiente']
            )) {
            return response()->json([
                'message' => 'No tiene acceso a este examen o ambiente.',
                'code' => 'CONTROL_NO_ASIGNADO',
                'error' => 'CONTROL_NO_ASIGNADO',
            ], 403);
        }

        if ($request->user()?->rolCanonico() === 'DOCENTE'
            && !Examen::query()->deDocente($request->user())->whereKey($validated['id_examen'])->exists()) {
            return response()->json(['message' => 'No tiene acceso a este examen.'], 403);
        }

        // Buscar habilitación
        $habilitacion = null;

        if (!empty($validated['id_habilitacion'])) {
            $habilitacion = Habilitacion::with([
                'estudiante.foto',
                'asignacionAmbiente.ambiente',
            ])->find($validated['id_habilitacion']);
        } elseif (!empty($validated['id_estudiante'])) {
            $habilitacion = Habilitacion::with([
                'estudiante.foto',
                'asignacionAmbiente.ambiente',
            ])
                ->where('id_estudiante', $validated['id_estudiante'])
                ->where('id_examen', $validated['id_examen'])
                ->first();
        }

        if (
            !$habilitacion
            || (int) $habilitacion->id_examen !== (int) $validated['id_examen']
        ) {
            return response()->json(HabilitacionService::rechazoPertenencia((int) $validated['id_examen']), 422);
        }

        $rechazoSala = $this->respuestaSiEstudianteFueraDeSalaControl($request, $habilitacion);
        if ($rechazoSala) {
            return $rechazoSala;
        }

        // Validar estado de habilitación
        if (strtoupper(trim((string) $habilitacion->estado)) !== 'HABILITADO') {
            return response()->json([
                'message' => 'El estudiante no se encuentra habilitado para este examen.',
                'code'    => CodigoErrorVerificacion::NO_HABILITADO->value,
                'error'   => CodigoErrorVerificacion::NO_HABILITADO->value,
                'estudiante' => VerificacionResource::datosEstudiante($habilitacion->estudiante),
            ], 403);
        }

        // Validar que la asignación de ambiente pertenezca al examen
        $asignacionAmbiente = AsignacionAmbiente::find(
            $validated['id_asignacion_ambiente']
        );

        if (
            !$asignacionAmbiente
            || (int) $asignacionAmbiente->id_examen !== (int) $validated['id_examen']
        ) {
            return response()->json([
                'message' => 'El ambiente seleccionado no corresponde a este examen.',
                'code'    => CodigoErrorVerificacion::AMBIENTE_NO_CORRESPONDE->value,
                'error'   => CodigoErrorVerificacion::AMBIENTE_NO_CORRESPONDE->value,
            ], 422);
        }

        // Validar correspondencia del ambiente
        $resultado = $ambienteService->validarCorrespondencia(
            $habilitacion,
            (int) $validated['id_asignacion_ambiente']
        );

        if (!$resultado['valido']) {
            return response()->json([
                'message'           => 'El estudiante está asignado a otra aula.',
                'code'              => CodigoErrorVerificacion::AULA_INCORRECTA->value,
                'error'             => CodigoErrorVerificacion::AULA_INCORRECTA->value,
                'ambiente_asignado' => $resultado['ambiente_asignado'],
                'estudiante'        => VerificacionResource::datosEstudiante($habilitacion->estudiante),
                'confirmacion_suplantacion' => SuplantacionService::token(
                    $request->user(),
                    (int) $habilitacion->id_estudiante,
                    (int) $habilitacion->id_examen,
                    (int) $validated['id_asignacion_ambiente'],
                    CodigoErrorVerificacion::AULA_INCORRECTA->value
                ),
            ], 422);
        }

        return response()->json([
            'valido'            => true,
            'coincide'          => true,
            'message'           => 'El ambiente corresponde al estudiante.',
            'ambiente_asignado' => $resultado['ambiente_asignado'],
        ], 200);
    }
}
