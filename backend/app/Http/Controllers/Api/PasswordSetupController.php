<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\ConfiguracionContrasenaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PasswordSetupController extends Controller
{
    private const TOKEN = ['required', 'string', 'regex:/\A[1-9][0-9]{0,17}\.[A-Za-z0-9]{64}\z/'];

    public function verificar(Request $request, ConfiguracionContrasenaService $configuracion): JsonResponse
    {
        $datos = $request->validate(['token' => self::TOKEN]);

        return $configuracion->esValido($datos['token'])
            ? response()->json(['valido' => true])
            : $this->enlaceInvalido();
    }

    public function configurar(Request $request, ConfiguracionContrasenaService $configuracion): JsonResponse
    {
        $datos = $request->validate([
            'token' => self::TOKEN,
            'password' => ['required', 'string', 'min:8', 'max:72', 'confirmed', 'regex:/[a-zA-Z]/', 'regex:/[0-9]/',
                function ($atributo, $valor, $error) {
                    if (is_string($valor) && (strlen($valor) > 72 || str_contains($valor, "\0"))) {
                        $error('La contraseña contiene caracteres inválidos o supera los 72 bytes.');
                    }
                },
            ],
        ]);

        return $configuracion->configurar($datos['token'], $datos['password'])
            ? response()->json(['message' => 'Contraseña configurada correctamente. Ya puedes iniciar sesión.'])
            : $this->enlaceInvalido();
    }

    private function enlaceInvalido(): JsonResponse
    {
        return response()->json(['message' => 'El enlace es inválido o ha expirado.'], 422);
    }
}
