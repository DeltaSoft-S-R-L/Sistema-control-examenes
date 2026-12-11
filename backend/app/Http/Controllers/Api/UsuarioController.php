<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreUsuarioRequest;
use App\Models\Usuario;
use App\Mail\BienvenidaUsuarioMail;
use Illuminate\Support\Facades\Mail;
use App\Utilities\PasswordHasher;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Support\Str;

class UsuarioController extends Controller
{
    /**
     * Registrar un nuevo usuario (USR-01, Tarea #6).
     *
     * Integra validación (#5), hashing criptográfico (#2) y
     * asignación de rol (#7).
     */
    public function store(StoreUsuarioRequest $request)
    {
        $data = $request->validated();
        $estado = 'ACTIVO';
        if (isset($data['estado'])) {
            $estado = strtoupper($data['estado']);
        } elseif (isset($data['is_active'])) {
            $estado = filter_var($data['is_active'], FILTER_VALIDATE_BOOLEAN) ? 'ACTIVO' : 'REVOCADO';
        }

        $usuario = Usuario::create([
            'nombre'        => $data['nombre'],
            'apellido'      => $data['apellido'],
            'correo'        => $data['correo'],
            'username'      => $data['username'],
            'password_hash' => PasswordHasher::hash(
    $request->boolean('enviar_correo')
        ? bin2hex(random_bytes(32))
        : $data['password']
),
            'id_rol'        => $data['id_rol'],
            'estado'        => $estado,
        ]);

        // Cargar la relación de rol para incluirla en la respuesta
        $usuario->load('rol');
        
$tokenConfiguracion = null;

if ($request->boolean('enviar_correo')) {
    // Invalidar cualquier token de configuración anterior.
    DB::table('password_setup_tokens')
        ->where('id_usuario', $usuario->id_usuario)
        ->delete();

    // Generar un token criptográficamente seguro.
    $tokenConfiguracion = Str::random(64);

    // Guardar solamente su hash, nunca el token original.
    DB::table('password_setup_tokens')->insert([
        'id_usuario' => $usuario->id_usuario,
        'token_hash' => hash('sha256', $tokenConfiguracion),
        'expires_at' => now()->addMinutes(30),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}
        $correoEnviado = false;
        $errorCorreo = false;

if ($request->boolean('enviar_correo')) {
    try {
        $enlaceConfiguracion = rtrim(
    config('app.frontend_url'),
    '/'
) . '/configurar-contrasena?token=' . urlencode($tokenConfiguracion);

Mail::to($usuario->correo)->send(
    new BienvenidaUsuarioMail($usuario, $enlaceConfiguracion)
);

        $correoEnviado = true;
    } catch (\Throwable $e) {
        $errorCorreo = true;

        report($e);
    }
}

        return response()->json([
    'message' => $errorCorreo
        ? 'Usuario registrado correctamente, pero no se pudo enviar el correo.'
        : 'Usuario registrado correctamente.',
    'usuario' => $usuario,
    'correo_enviado' => $correoEnviado,
], 201);
    }

    /**
     * Listar usuarios de forma paginada y con filtros.
     */
    public function index(Request $request)
    {
        $filtros = $request->validate([
            'id_facultad' => ['sometimes', 'nullable', 'integer', 'exists:facultad,id_facultad'],
            'id_carrera' => ['sometimes', 'nullable', 'integer', 'exists:carrera,id_carrera'],
            'id_asignatura' => ['sometimes', 'nullable', 'integer', 'exists:asignatura,id_asignatura'],
        ]);

        // Las cuentas ESTUDIANTE se administran desde la página de estudiantes.
        $query = Usuario::with('rol')->whereHas('rol', function ($rolQuery) {
            $rolQuery->where('nombre', '<>', 'ESTUDIANTE');
        });

        if ($request->filled('rol')) {
            $rolId = $request->input('rol');
            $query->where('id_rol', $rolId);
        }

        if ($request->filled('buscar')) {
            $buscar = trim($request->input('buscar'));
            $operador = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where(function ($q) use ($buscar, $operador) {
                $q->where('nombre', $operador, '%' . $buscar . '%')
                  ->orWhere('apellido', $operador, '%' . $buscar . '%')
                  ->orWhere('username', $operador, '%' . $buscar . '%')
                  ->orWhere('correo', $operador, '%' . $buscar . '%');
            });
        }

        $aplicaFiltroAcademico = collect($filtros)
            ->contains(fn ($valor) => $valor !== null && $valor !== '');

        if ($aplicaFiltroAcademico) {
            $query->whereHas('rol', fn ($rolQuery) => $rolQuery->where('nombre', 'DOCENTE'));
            $query->whereExists(function ($asignaciones) use ($filtros) {
                $asignaciones->selectRaw('1')
                    ->from('docente_asignatura as da')
                    ->join('carrera as c', 'c.id_carrera', '=', 'da.id_carrera')
                    ->whereColumn('da.id_usuario', 'usuario.id_usuario');

                if (!empty($filtros['id_facultad'])) {
                    $asignaciones->where('c.id_facultad', $filtros['id_facultad']);
                }
                if (!empty($filtros['id_carrera'])) {
                    $asignaciones->where('da.id_carrera', $filtros['id_carrera']);
                }
                if (!empty($filtros['id_asignatura'])) {
                    $asignaciones->where('da.id_asignatura', $filtros['id_asignatura']);
                }
            });
        }

        $usuarios = $query->orderBy('apellido')
            ->orderBy('nombre')
            ->paginate(20);

        return response()->json($usuarios);
    }

    /**
     * Mostrar el detalle de un usuario.
     */
    public function show(string $id)
    {
        $usuario = Usuario::with('rol')->find($id);

        if (!$usuario) {
            return response()->json([
                'message' => 'Usuario no encontrado.',
            ], 404);
        }

        return response()->json($usuario);
    }

    /**
     * Actualizar usuario.
     */
    public function update(Request $request, Usuario $usuario)
    {
        if ($request->has('estado') && is_string($request->input('estado'))) {
            $request->merge([
                'estado' => strtoupper(trim($request->input('estado'))),
            ]);
        }

        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:100'],
            'apellido' => ['required', 'string', 'max:100'],
            'correo' => [
                'required',
                'email',
                'max:150',
                'regex:/^[^@\s]+@(umss\.edu\.bo|gmail\.com)$/i',
                Rule::unique('usuario', 'correo')
                    ->ignore($usuario->id_usuario, 'id_usuario'),
            ],
            'username' => [
                'required',
                'string',
                'max:50',
                Rule::unique('usuario', 'username')
                    ->ignore($usuario->id_usuario, 'id_usuario'),
            ],
            'id_rol' => [
                'required',
                'integer',
                Rule::exists('rol', 'id_rol'),
            ],
            'estado' => [
                'sometimes',
                'required_without:is_active',
                Rule::in(['ACTIVO', 'REVOCADO', 'activo', 'revocado']),
            ],
            'is_active' => [
                'sometimes',
                'boolean',
            ],
        ]);

        if ($request->has('is_active') && !isset($datos['estado'])) {
            $datos['estado'] = $request->boolean('is_active') ? 'ACTIVO' : 'REVOCADO';
        }

        if (isset($datos['estado'])) {
            $datos['estado'] = strtoupper($datos['estado']);
        }

        $usuario->update($datos);

        // Si el estado se actualizó a REVOCADO, invalidar inmediatamente todos los tokens y sesiones (USR-03)
        if (($datos['estado'] ?? null) === 'REVOCADO') {
            $usuario->tokens()->delete();
            if (Schema::hasTable('sessions')) {
                DB::table('sessions')->where('user_id', $usuario->id_usuario)->delete();
            }
        }

        $usuario->load('rol');

        return response()->json($usuario);
    }

    /**
     * Eliminar la cuenta sin borrar sus registros históricos.
     */
    public function destroy(Request $request, string $id)
    {
        $admin = $request->user();
        $admin?->loadMissing('rol');

        if (!$admin || strtoupper((string) $admin->rol?->nombre) !== 'ADMINISTRADOR') {
            return response()->json([
                'message' => 'Solo un administrador puede eliminar usuarios.',
            ], 403);
        }

        $usuario = Usuario::find($id);
        if (!$usuario) {
            return response()->json([
                'message' => 'Usuario no encontrado.',
            ], 404);
        }

        if ((int) $admin->id_usuario === (int) $usuario->id_usuario) {
            return response()->json([
                'message' => 'No puede eliminar su propia cuenta.',
            ], 422);
        }

        DB::transaction(function () use ($usuario) {
            $usuario->tokens()->delete();

            if (Schema::hasTable('sessions')) {
                DB::table('sessions')->where('user_id', $usuario->id_usuario)->delete();
            }

            if (Schema::hasTable('docente_asignatura')) {
                DB::table('docente_asignatura')->where('id_usuario', $usuario->id_usuario)->delete();
            }

            $usuario->delete();
        });

        return response()->json([
            'message' => 'Usuario eliminado correctamente.',
        ]);
    }

    /**
     * Revocar acceso a un usuario (USR-03).
     *
     * Cambia el estado a 'REVOCADO', invalida todos sus tokens de Sanctum y sesiones
     * e impide la auto-revocación del administrador.
     */
    public function revocar(Request $request, string $id)
    {
        // 1. Validar autorización de rol (solo ADMINISTRADOR)
        $admin = $request->user();
        if (!$admin || strtoupper($admin->rol?->nombre ?? '') !== 'ADMINISTRADOR') {
            return response()->json([
                'message' => 'No tiene permisos para realizar esta acción.',
            ], 403);
        }

        // 2. Validar existencia del usuario objetivo
        $usuario = Usuario::with('rol')->find($id);
        if (!$usuario) {
            return response()->json([
                'message' => 'Usuario no encontrado.',
            ], 404);
        }

        // 3. Impedir auto-revocación
        if ((int) $admin->id_usuario === (int) $usuario->id_usuario) {
            return response()->json([
                'message' => 'No puede revocar su propia cuenta de administrador.',
            ], 422);
        }

        // 4. Actualizar estado a REVOCADO
        $usuario->update([
            'estado' => 'REVOCADO',
        ]);

        // 5. Invalidar todas las sesiones / tokens Sanctum del usuario revocado (USR-03)
        $usuario->tokens()->delete();
        if (Schema::hasTable('sessions')) {
            DB::table('sessions')->where('user_id', $usuario->id_usuario)->delete();
        }

        $usuario->load('rol');

        return response()->json([
            'message' => 'Cuenta revocada exitosamente',
            'data'    => $usuario,
        ], 200);
    }
}
