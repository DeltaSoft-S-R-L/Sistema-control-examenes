<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Usuario;
use App\Utilities\PasswordHasher;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\DB;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $request->validate([
            'username' => 'required|string',
            'password' => 'required|string',
        ]);

        $identificador = trim($request->username);
        $usuario = Usuario::where(function ($query) use ($identificador) {
            $query->where('username', $identificador)
                ->orWhere('correo', $identificador);
        })
            ->first();

        if (! $usuario || ! PasswordHasher::verify($request->password, $usuario->password_hash)) {
            throw ValidationException::withMessages([
                'username' => ['Las credenciales son incorrectas.'],
            ]);
        }

        if (strtoupper($usuario->estado) !== 'ACTIVO') {
            throw ValidationException::withMessages([
                'username' => ['Su cuenta se encuentra inactiva o revocada. Contacte al administrador.'],
            ]);
        }

        // Un usuario activo puede iniciar sesión con su contraseña actual.
        $expiresAt = now()->addMinutes((int) config('sanctum.expiration'));
        $token = $usuario->createToken('api-token', ['*'], $expiresAt)->plainTextToken;

        return response()->json([
            'token' => $token,
            'usuario' => $this->perfilUsuario($usuario),
        ]);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Sesión cerrada correctamente.']);
    }

    public function me(Request $request)
    {
        return response()->json($this->perfilUsuario($request->user()));
    }

    private function perfilUsuario(Usuario $usuario): array
    {
        $usuario->load('rol');
        $rol = $usuario->rol?->nombre;

        // Respaldo directo para que el perfil no pierda el rol si la
        // relación Eloquent ya estaba cargada sin su fila relacionada.
        if (!$rol && $usuario->id_rol) {
            $rol = DB::table('rol')
                ->where('id_rol', $usuario->id_rol)
                ->value('nombre');
        }

        return [
            'id'        => $usuario->id_usuario,
            'nombre'    => $usuario->nombre,
            'apellido'  => $usuario->apellido,
            'username'  => $usuario->username,
            'correo'    => $usuario->correo,
            'rol'       => $rol,
            'estado'    => $usuario->estado,
            'is_active' => $usuario->is_active,
        ];
    }
}
