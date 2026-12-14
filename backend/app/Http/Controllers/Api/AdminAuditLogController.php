<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\Request;

class AdminAuditLogController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'buscar' => ['nullable', 'string', 'max:120'],
            'accion' => ['nullable', 'string', 'max:100'],
            'entidad' => ['nullable', 'string', 'max:100'],
            'id_usuario' => ['nullable', 'integer', 'exists:usuario,id_usuario'],
            'desde' => ['nullable', 'date'],
            'hasta' => ['nullable', 'date', 'after_or_equal:desde'],
            'per_page' => ['nullable', 'integer', 'min:10', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = AuditLog::query()->with('usuario:id_usuario,username,nombre,apellido,correo');
        $query->when($filters['buscar'] ?? null, function ($logs, $buscar) {
            $logs->where(function ($subquery) use ($buscar) {
                $patron = '%'.mb_strtolower($buscar).'%';
                $subquery->whereRaw('LOWER(accion) LIKE ?', [$patron])
                    ->orWhereRaw('LOWER(entidad) LIKE ?', [$patron])
                    ->orWhereRaw('LOWER(COALESCE(id_registro, \'\')) LIKE ?', [$patron])
                    ->orWhereHas('usuario', fn ($usuario) => $usuario
                        ->whereRaw('LOWER(username) LIKE ?', [$patron])
                        ->orWhereRaw('LOWER(nombre) LIKE ?', [$patron])
                        ->orWhereRaw('LOWER(apellido) LIKE ?', [$patron])
                        ->orWhereRaw('LOWER(correo) LIKE ?', [$patron]));
            });
        });

        foreach (['accion', 'entidad', 'id_usuario'] as $campo) {
            if (!empty($filters[$campo])) $query->where($campo, $filters[$campo]);
        }
        if (!empty($filters['desde'])) $query->whereDate('fecha_hora', '>=', $filters['desde']);
        if (!empty($filters['hasta'])) $query->whereDate('fecha_hora', '<=', $filters['hasta']);

        $totalHoy = AuditLog::whereDate('fecha_hora', today())->count();

        return response()->json([
            'resumen' => ['total_hoy' => $totalHoy],
            'data' => $query->orderByDesc('fecha_hora')->orderByDesc('id_audit_log')
                ->paginate((int) ($filters['per_page'] ?? 25)),
            'filtros' => [
                'acciones' => AuditLog::query()->select('accion')->distinct()->orderBy('accion')->pluck('accion'),
                'entidades' => AuditLog::query()->select('entidad')->distinct()->orderBy('entidad')->pluck('entidad'),
            ],
        ]);
    }
}
