<?php

namespace App\Services;

use App\Models\Usuario;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

class SuplantacionService
{
    public static function token(Usuario $operador, int $estudiante, int $examen, ?int $ambiente, string $motivo): string
    {
        return Crypt::encryptString(json_encode([
            'proposito' => 'confirmar_suplantacion',
            'id_usuario' => (int) $operador->id_usuario,
            'id_estudiante' => $estudiante,
            'id_examen' => $examen,
            'id_asignacion_ambiente' => $ambiente,
            'motivo_rechazo' => $motivo,
            'vence' => now()->addMinutes(5)->timestamp,
        ], JSON_THROW_ON_ERROR));
    }

    public static function leer(string $token, Usuario $operador): array
    {
        try {
            $datos = json_decode(Crypt::decryptString($token), true, flags: JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            abort(403, 'La confirmación no es válida. Verifica nuevamente al estudiante.');
        }

        abort_unless(
            ($datos['proposito'] ?? null) === 'confirmar_suplantacion'
                && $datos['id_usuario'] === (int) $operador->id_usuario,
            403,
            'La confirmación no corresponde a tu sesión.'
        );
        abort_if($datos['vence'] <= now()->timestamp, 422, 'La confirmación venció. Verifica nuevamente al estudiante.');

        return $datos;
    }
}
