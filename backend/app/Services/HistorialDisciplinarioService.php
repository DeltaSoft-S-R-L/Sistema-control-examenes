<?php

namespace App\Services;

use App\Enums\AccionAuditoria;
use App\Enums\MotivoExpulsion;
use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Builder;

class HistorialDisciplinarioService
{
    private static function expulsiones(int $idEstudiante): Builder
    {
        return AuditLog::query()
            ->where('entidad', 'expulsion')
            ->where('accion', AccionAuditoria::REGISTRO_EXPULSION_ESTUDIANTE->value)
            ->where(function (Builder $query) use ($idEstudiante) {
                $query->whereJsonContains('informacion->id_estudiante', $idEstudiante)
                    ->orWhereJsonContains('informacion->id_estudiante', (string) $idEstudiante);
            });
    }

    public static function tieneAntecedentes(int $idEstudiante): bool
    {
        return self::expulsiones($idEstudiante)->exists();
    }

    public static function antecedentes(int $idEstudiante): array
    {
        $antecedentes = [];

        foreach (self::expulsiones($idEstudiante)->latest('fecha_hora')->orderByDesc('id_audit_log')->get() as $registro) {
            $motivo = MotivoExpulsion::tryFrom($registro->informacion['motivo'] ?? '');
            if ($motivo === null) {
                continue;
            }

            $antecedentes[] = [
                'id' => (int) $registro->getKey(),
                'motivo' => $motivo->value,
                'etiqueta' => $motivo->etiqueta(),
                'detalle' => $motivo === MotivoExpulsion::OTRO ? ($registro->informacion['descripcion'] ?? null) : null,
                'fecha_hora' => $registro->fecha_hora?->toIso8601String(),
            ];
        }

        return $antecedentes;
    }
}
