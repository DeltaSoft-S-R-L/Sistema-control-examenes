<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ControladorExamen;
use App\Models\Rol;
use App\Models\Usuario;
use App\Services\ActivacionCuentaService;
use App\Utilities\PasswordHasher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ControladorPersonalController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $esAdministrador = strtoupper((string) $request->user()?->rol?->nombre) === 'ADMINISTRADOR';

        $query = Usuario::query()
            ->with('rol')
            ->withCount('asignacionesControlador')
            ->whereHas('rol', fn ($rol) => $rol->where('nombre', 'CONTROL_INGRESO'))
            ->orderBy('apellido')
            ->orderBy('nombre');

        if ($esAdministrador) {
            $query->with('docentesPropietarios:id_usuario,nombre,apellido');
        } else {
            $query->whereIn('id_usuario', function ($propiedad) use ($request) {
                $propiedad->select('id_controlador')
                    ->from('docente_controlador')
                    ->where('id_docente', $request->user()->id_usuario);
            });
        }

        return response()->json(['data' => $query->get()]);
    }

    public function store(Request $request, ActivacionCuentaService $activacion): JsonResponse
    {
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'min:2', 'max:100'],
            'apellido' => ['required', 'string', 'min:2', 'max:100'],
            'correo' => [
                'required', 'email', 'max:150',
                'regex:/^[^@\s]+@(umss\.edu\.bo|gmail\.com)$/i',
                'unique:usuario,correo',
            ],
            'username' => ['required', 'string', 'min:3', 'max:50', 'regex:/^[a-zA-Z0-9_]+$/', 'unique:usuario,username'],
        ]);

        $rol = Rol::query()->where('nombre', 'CONTROL_INGRESO')->first();
        if (!$rol) {
            return response()->json(['message' => 'No está configurado el rol de control de ingreso.'], 500);
        }

        $controlador = DB::transaction(function () use ($datos, $rol, $request) {
            $controlador = Usuario::create([
                'nombre' => trim($datos['nombre']),
                'apellido' => trim($datos['apellido']),
                'correo' => trim($datos['correo']),
                'username' => trim($datos['username']),
                'password_hash' => PasswordHasher::hash(bin2hex(random_bytes(32))),
                'id_rol' => $rol->id_rol,
                'estado' => 'ACTIVO',
            ]);

            DB::table('docente_controlador')->insert([
                'id_docente' => $request->user()->id_usuario,
                'id_controlador' => $controlador->id_usuario,
                'created_at' => now(),
            ]);

            return $controlador;
        });

        $correoEnviado = false;
        try {
            $activacion->enviarEnlace($controlador->load('rol'));
            $correoEnviado = true;
        } catch (\Throwable $error) {
            report($error);
        }

        return response()->json([
            'message' => $correoEnviado
                ? 'Personal de control creado. Se envió el enlace para establecer su contraseña.'
                : 'Personal de control creado, pero no se pudo enviar el enlace de contraseña.',
            'correo_enviado' => $correoEnviado,
            'usuario' => $controlador->loadCount('asignacionesControlador'),
        ], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $controlador = $this->controladorPropio($request, $id);
        if (!$controlador) {
            return response()->json(['message' => 'El controlador no está bajo tu responsabilidad.'], 404);
        }

        $datos = $request->validate([
            'nombre' => ['required', 'string', 'min:2', 'max:100'],
            'apellido' => ['required', 'string', 'min:2', 'max:100'],
            'correo' => [
                'required', 'email', 'max:150',
                'regex:/^[^@\s]+@(umss\.edu\.bo|gmail\.com)$/i',
                Rule::unique('usuario', 'correo')->ignore($controlador->id_usuario, 'id_usuario'),
            ],
            'username' => [
                'required', 'string', 'min:3', 'max:50', 'regex:/^[a-zA-Z0-9_]+$/',
                Rule::unique('usuario', 'username')->ignore($controlador->id_usuario, 'id_usuario'),
            ],
            'estado' => ['required', Rule::in(['ACTIVO', 'REVOCADO'])],
        ]);

        $controlador->update([
            'nombre' => trim($datos['nombre']),
            'apellido' => trim($datos['apellido']),
            'correo' => trim($datos['correo']),
            'username' => trim($datos['username']),
            'estado' => $datos['estado'],
        ]);

        return response()->json(['usuario' => $controlador->fresh(['rol'])->loadCount('asignacionesControlador')]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $controlador = $this->controladorPropio($request, $id);
        if (!$controlador) {
            return response()->json(['message' => 'El controlador no está bajo tu responsabilidad.'], 404);
        }

        $materiasDocente = DB::table('docente_asignatura')
            ->where('id_usuario', $request->user()->id_usuario)
            ->select('id_asignatura');
        $tieneAsignaciones = ControladorExamen::query()
            ->where('id_usuario', $controlador->id_usuario)
            ->whereHas('examen', fn ($examen) => $examen->whereIn('id_asignatura', $materiasDocente))
            ->exists();

        if ($tieneAsignaciones) {
            return response()->json([
                'message' => 'Retira primero a este controlador de tus exámenes antes de quitarlo de tu personal.',
            ], 409);
        }

        DB::table('docente_controlador')
            ->where('id_docente', $request->user()->id_usuario)
            ->where('id_controlador', $controlador->id_usuario)
            ->delete();

        return response()->json(['message' => 'Controlador retirado de tu personal.']);
    }

    private function controladorPropio(Request $request, int $id): ?Usuario
    {
        return Usuario::query()
            ->whereKey($id)
            ->whereHas('rol', fn ($rol) => $rol->where('nombre', 'CONTROL_INGRESO'))
            ->whereIn('id_usuario', function ($propiedad) use ($request) {
                $propiedad->select('id_controlador')
                    ->from('docente_controlador')
                    ->where('id_docente', $request->user()->id_usuario);
            })
            ->first();
    }
}
