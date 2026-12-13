<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Usuario;
use App\Services\ConfirmacionRegistroService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ConfirmacionRegistroController extends Controller
{
    public function __invoke(Request $request, int $id, ConfirmacionRegistroService $confirmacion): JsonResponse
    {
        $actor = $request->user();
        $cuentas = Usuario::query();
        if ($actor->rolCanonico() === 'DOCENTE') {
            $cuentas->whereHas('rol', fn ($rol) => $rol->where('nombre', 'CONTROL_INGRESO'))
                ->whereHas('docentesPropietarios', fn ($docentes) => $docentes->whereKey($actor->getKey()));
        }

        $cuenta = $cuentas->findOrFail($id);
        if (!$cuenta->is_active || !filter_var($cuenta->correo, FILTER_VALIDATE_EMAIL)) {
            return response()->json(['message' => 'La cuenta debe estar activa y tener un correo válido.'], 422);
        }

        if (!$confirmacion->enviar($cuenta)) {
            return response()->json(['message' => 'No se pudo enviar el correo. Puedes reintentarlo desde esta cuenta.'], 503);
        }

        $mensaje = config('mail.default') === 'log'
            ? 'El correo se registró en el log local. Para entregarlo al destinatario, configura SMTP.'
            : 'Se procesó el reenvío del correo de confirmación.';

        return response()->json(['message' => $mensaje]);
    }
}
