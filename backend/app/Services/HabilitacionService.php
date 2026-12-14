<?php

namespace App\Services;

use App\Enums\CodigoErrorVerificacion;
use App\Models\Estudiante;
use App\Models\Examen;
use App\Models\Habilitacion;
use App\Models\Ingreso;
use App\Models\Incidencia;
use App\Models\AuditLog;

class HabilitacionService
{
    public static function rechazoPertenencia(int $idExamen): array
    {
        $tieneHabilitados = Habilitacion::where('id_examen', $idExamen)
            ->where('estado', 'HABILITADO')
            ->exists();

        $rechazo = [
            'message' => 'El estudiante no pertenece a este examen.',
            'code' => CodigoErrorVerificacion::NO_ASOCIADO->value,
            'error' => CodigoErrorVerificacion::NO_ASOCIADO->value,
        ];

        if (!$tieneHabilitados) {
            $rechazo['message'] = 'Este examen aún no cuenta con estudiantes habilitados.';
            $rechazo['motivo_rechazo'] = CodigoErrorVerificacion::EXAMEN_SIN_HABILITADOS->value;
        }

        return $rechazo;
    }

    /**
     * Consulta el estado de habilitación de un estudiante para una sesión de examen específica.
     *
     * @return array{estado: string, habilitado: bool, motivo: ?string, id_habilitacion: ?int, ingreso_previo?: array{fecha_hora: ?string, ambiente: ?string}}
     */
    public static function verificarHabilitacion(Estudiante $estudiante, Examen $examen): array
    {
        $habilitacion = Habilitacion::where('id_estudiante', $estudiante->id_estudiante)
            ->where('id_examen', $examen->id_examen)
            ->first();

        // 1. Estudiante no asociado al examen
        if (!$habilitacion) {
            return [
                'estado'          => 'NO_ASOCIADO',
                'habilitado'      => false,
                'motivo'          => 'El estudiante no está asociado a este examen.',
                'id_habilitacion' => null,
                'id_asignacion_ambiente' => null,
                'autorizacion_excepcional' => null,
            ];
        }

        $estado = strtoupper($habilitacion->estado ?? '');

        $ingresoPrevio = Ingreso::with(['asignacionAmbiente.ambiente', 'expulsion'])
            ->where('id_habilitacion', $habilitacion->id_habilitacion)
            ->where('id_examen', $examen->id_examen)
            ->orderBy('fecha_hora')
            ->first();

        // Un ingreso previo siempre debe advertirse, aunque luego cambie el
        // estado de habilitación del estudiante.
        if ($ingresoPrevio) {
            if ($estado === 'EXPULSADO' && $ingresoPrevio->expulsion) {
                $expulsion = $ingresoPrevio->expulsion;
                return [
                    'estado' => 'EXPULSADO',
                    'habilitado' => false,
                    'motivo' => $expulsion->motivo,
                    'id_habilitacion' => $habilitacion->id_habilitacion,
                    'id_asignacion_ambiente' => $habilitacion->id_asignacion_ambiente,
                    'autorizacion_excepcional' => null,
                    'ingreso_previo' => [
                        'fecha_hora' => $ingresoPrevio->fecha_hora?->toIso8601String(),
                        'ambiente' => $ingresoPrevio->asignacionAmbiente?->ambiente?->nombre,
                        'expulsion' => [
                            'id_expulsion' => $expulsion->id_expulsion,
                            'motivo' => $expulsion->motivo,
                            'fecha_hora' => $expulsion->fecha_hora?->toIso8601String(),
                            'descripcion' => Incidencia::where('id_examen', $examen->id_examen)
                                ->where('id_estudiante', $estudiante->id_estudiante)
                                ->where('tipo', $expulsion->motivo)
                                ->latest('fecha_hora')->value('descripcion'),
                        ],
                    ],
                ];
            }
            return [
                'estado'          => 'REINGRESO',
                'habilitado'      => false,
                'motivo'          => 'El estudiante ya registró un ingreso para este examen.',
                'id_habilitacion' => $habilitacion->id_habilitacion,
                'id_asignacion_ambiente' => $habilitacion->id_asignacion_ambiente,
                'autorizacion_excepcional' => null,
                'ingreso_previo'  => [
                    'fecha_hora' => $ingresoPrevio->fecha_hora?->toIso8601String(),
                    'ambiente'   => $ingresoPrevio->asignacionAmbiente?->ambiente?->nombre,
                ],
            ];
        }

        // 2. Estudiante inhabilitado con motivo
        if ($estado === 'NO_HABILITADO') {
            return [
                'estado'          => 'NO_HABILITADO',
                'habilitado'      => false,
                'motivo'          => $habilitacion->motivo_detalle ?: $habilitacion->motivo ?: 'Inhabilitado para rendir este examen.',
                'id_habilitacion' => $habilitacion->id_habilitacion,
                'id_asignacion_ambiente' => $habilitacion->id_asignacion_ambiente,
                'autorizacion_excepcional' => null,
            ];
        }

        // 3. Estudiante habilitado
        if ($estado === 'HABILITADO') {
            $autorizacionExcepcional = self::obtenerAutorizacionExcepcionalActiva($habilitacion);

            return [
                'estado'          => 'HABILITADO',
                'habilitado'      => true,
                'motivo'          => null,
                'id_habilitacion' => $habilitacion->id_habilitacion,
                'id_asignacion_ambiente' => $habilitacion->id_asignacion_ambiente,
                'autorizacion_excepcional' => $autorizacionExcepcional ? [
                    'id_audit_log' => (int) $autorizacionExcepcional->id_audit_log,
                    'motivo' => $autorizacionExcepcional->informacion['motivo'] ?? null,
                    'fecha_hora' => $autorizacionExcepcional->fecha_hora?->toIso8601String(),
                    'autorizado_por' => [
                        'id_usuario' => $autorizacionExcepcional->id_usuario
                            ? (int) $autorizacionExcepcional->id_usuario
                            : null,
                        'nombre' => trim(implode(' ', array_filter([
                            $autorizacionExcepcional->usuario?->nombre,
                            $autorizacionExcepcional->usuario?->apellido,
                        ]))),
                    ],
                ] : null,
            ];
        }

        // En caso de cualquier otro estado imprevisto
        return [
            'estado'          => $estado ?: 'NO_HABILITADO',
            'habilitado'      => false,
            'motivo'          => $habilitacion->motivo ?: 'Estado de habilitación no válido.',
            'id_habilitacion' => $habilitacion->id_habilitacion,
            'id_asignacion_ambiente' => $habilitacion->id_asignacion_ambiente,
            'autorizacion_excepcional' => null,
        ];
    }

    /**
     * Devuelve la autorización más reciente que corresponde al estado vigente
     * de la habilitación. Una autorización anterior a una inhabilitación nueva
     * no debe permitir el ingreso ni etiquetarlo como excepcional.
     */
    public static function obtenerAutorizacionExcepcionalActiva(Habilitacion $habilitacion): ?AuditLog
    {
        if (strtoupper(trim((string) $habilitacion->estado)) !== 'HABILITADO') {
            return null;
        }

        $query = AuditLog::with('usuario')
            ->where('accion', 'AUTORIZACION_EXCEPCIONAL')
            ->where('entidad', 'habilitacion')
            ->where('id_registro', (string) $habilitacion->id_habilitacion);

        if ($habilitacion->inhabilitado_at) {
            $query->where('fecha_hora', '>', $habilitacion->inhabilitado_at);
        }

        return $query
            ->orderByDesc('fecha_hora')
            ->orderByDesc('id_audit_log')
            ->first();
    }
}
