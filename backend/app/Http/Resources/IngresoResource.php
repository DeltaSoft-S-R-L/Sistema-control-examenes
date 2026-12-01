<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use App\Models\Incidencia;

class IngresoResource extends JsonResource
{
    public static $wrap = null;

    public function toArray(Request $request): array
    {
        return [
            'id_ingreso' => $this->id_ingreso,
            'id' => $this->id_ingreso,
            'id_examen' => (int) $this->id_examen,
            'id_habilitacion' => (int) $this->id_habilitacion,
            'id_asignacion_ambiente' => (int) $this->id_asignacion_ambiente,
            'id_usuario' => (int) $this->id_usuario,
            'controlador_id' => (int) $this->id_usuario,
            'tipo_ingreso' => $this->tipo_ingreso ?: 'NORMAL',
            'fecha_hora' => $this->fecha_hora?->toIso8601String() ?? (string) $this->fecha_hora,
            'autorizacion_excepcional' => $this->whenLoaded('autorizacionExcepcional', function () {
                $autorizacion = $this->autorizacionExcepcional;

                if (!$autorizacion) {
                    return null;
                }

                return [
                    'id_audit_log' => (int) $autorizacion->id_audit_log,
                    'motivo' => $autorizacion->informacion['motivo'] ?? null,
                    'fecha_hora' => $autorizacion->fecha_hora?->toIso8601String(),
                    'autorizado_por' => [
                        'id_usuario' => $autorizacion->id_usuario
                            ? (int) $autorizacion->id_usuario
                            : null,
                        'nombre' => trim(implode(' ', array_filter([
                            $autorizacion->usuario?->nombre,
                            $autorizacion->usuario?->apellido,
                        ]))),
                    ],
                ];
            }),
            'habilitacion' => $this->whenLoaded('habilitacion'),
            'asignacion_ambiente' => $this->whenLoaded('asignacionAmbiente'),
            'asignacionAmbiente' => $this->whenLoaded('asignacionAmbiente'),
            'usuario' => $this->whenLoaded('usuario'),
            'expulsion' => $this->whenLoaded('expulsion', fn () => $this->expulsion ? [
                'id_expulsion' => $this->expulsion->id_expulsion,
                'motivo' => $this->expulsion->motivo,
                'fecha_hora' => $this->expulsion->fecha_hora?->toIso8601String(),
                'descripcion' => Incidencia::where('id_examen', $this->id_examen)
                    ->where('id_estudiante', $this->habilitacion?->id_estudiante)
                    ->where('tipo', $this->expulsion->motivo)
                    ->latest('fecha_hora')->value('descripcion'),
            ] : null),
            'estado' => $this->expulsion ? 'EXPULSADO' : 'EN_SALA',
        ];
    }
}
