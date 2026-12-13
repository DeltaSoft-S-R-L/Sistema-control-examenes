<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreUsuarioRequest;
use App\Models\Rol;
use App\Models\Usuario;
use App\Services\AsignacionMateriasDocenteService;
use App\Services\ConfirmacionRegistroService;
use App\Utilities\PasswordHasher;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UsuarioController extends Controller
{
    /**
     * Registrar un nuevo usuario (USR-01, Tarea #6).
     *
     * Integra validación (#5), hashing criptográfico (#2) y
     * asignación de rol (#7).
     */
    public function store(
        StoreUsuarioRequest $request,
        AsignacionMateriasDocenteService $asignaciones,
        ConfirmacionRegistroService $confirmacion,
    ) {
        $data = $request->validated();
        $rol = Rol::query()->findOrFail($data['id_rol']);
        $materias = $data['materias'] ?? [];
        if ($materias !== [] && strtoupper($rol->nombre) !== 'DOCENTE') {
            throw ValidationException::withMessages([
                'materias' => 'Solo se pueden asignar materias a usuarios con rol Docente.',
            ]);
        }

        $estado = 'ACTIVO';
        if (isset($data['estado'])) {
            $estado = strtoupper($data['estado']);
        } elseif (isset($data['is_active'])) {
            $estado = filter_var($data['is_active'], FILTER_VALIDATE_BOOLEAN) ? 'ACTIVO' : 'REVOCADO';
        }

        $usuario = DB::transaction(function () use ($data, $rol, $estado, $materias, $asignaciones, $confirmacion) {
            $atributos = [
                'nombre' => $data['nombre'],
                'apellido' => $data['apellido'],
                'correo' => $data['correo'],
                'username' => $data['username'],
                'password_hash' => PasswordHasher::hash($data['password']),
                'id_rol' => $rol->id_rol,
                'estado' => $estado,
            ];

            $usuario = Usuario::create($atributos);
            if ($materias !== []) {
                $asignaciones->reemplazar($usuario, $materias);
            }
            $usuario->load('rol');
            $confirmacion->enviarAlConfirmar($usuario);

            return $usuario;
        });

        return response()->json([
            'message' => 'Usuario registrado correctamente.',
            'usuario' => $usuario,
        ], 201);
    }

    /**
     * Listar usuarios de forma paginada y con filtros.
     */
    public function index(Request $request)
    {
        if (strtoupper((string) $request->user()?->rol?->nombre) !== 'ADMINISTRADOR') {
            return response()->json(['message' => 'Solo un administrador puede consultar usuarios globalmente.'], 403);
        }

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
            $filtrarAsignaciones = function ($asignaciones, string $tablaMateria) use ($filtros) {
                foreach (['id_facultad' => 'c.id_facultad', 'id_carrera' => 'c.id_carrera',
                    'id_asignatura' => "$tablaMateria.id_asignatura"] as $filtro => $columna) {
                    if (!empty($filtros[$filtro])) {
                        $asignaciones->where($columna, $filtros[$filtro]);
                    }
                }
            };

            $query->where(function ($usuarios) use ($filtrarAsignaciones) {
                $usuarios->where(function ($docentes) use ($filtrarAsignaciones) {
                    $docentes->whereHas('rol', fn ($rol) => $rol->where('nombre', 'DOCENTE'))
                        ->whereExists(function ($asignaciones) use ($filtrarAsignaciones) {
                            $asignaciones->selectRaw('1')
                                ->from('docente_asignatura as da')
                                ->join('carrera as c', 'c.id_carrera', '=', 'da.id_carrera')
                                ->whereColumn('da.id_usuario', 'usuario.id_usuario');
                            $filtrarAsignaciones($asignaciones, 'da');
                        });
                })->orWhere(function ($controladores) use ($filtrarAsignaciones) {
                    $controladores->whereHas('rol', fn ($rol) => $rol->where('nombre', 'CONTROL_INGRESO'))
                        ->whereExists(function ($asignaciones) use ($filtrarAsignaciones) {
                            $asignaciones->selectRaw('1')
                                ->from('controlador_examen as ce')
                                ->join('examen as e', 'e.id_examen', '=', 'ce.id_examen')
                                ->join('carrera_asignatura as ca', 'ca.id_asignatura', '=', 'e.id_asignatura')
                                ->join('carrera as c', 'c.id_carrera', '=', 'ca.id_carrera')
                                ->whereColumn('ce.id_usuario', 'usuario.id_usuario')
                                ->whereNull('e.deleted_at');
                            $filtrarAsignaciones($asignaciones, 'e');
                        });
                });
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
        $usuario->loadMissing('rol');
        if (strtoupper((string) $usuario->rol?->nombre) === 'ESTUDIANTE') {
            return response()->json([
                'message' => 'Las cuentas estudiantiles se administran desde el módulo de estudiantes y conservan el acceso SIS/CI.',
            ], 403);
        }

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
                Rule::unique('usuario', 'correo')->whereNull('deleted_at')
                    ->ignore($usuario->id_usuario, 'id_usuario'),
            ],
            'username' => [
                'required',
                'string',
                'max:50',
                Rule::unique('usuario', 'username')->whereNull('deleted_at')
                    ->ignore($usuario->id_usuario, 'id_usuario'),
            ],
            'id_rol' => [
                'required',
                'integer',
                Rule::exists('rol', 'id_rol')->where(
                    fn ($query) => $query->where('nombre', '<>', 'ESTUDIANTE')
                ),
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
