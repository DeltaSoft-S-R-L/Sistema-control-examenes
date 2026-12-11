<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Ambiente;
use App\Services\ControladorAccesoService;
use App\Services\EstadoAmbienteService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AmbienteController extends Controller
{
    public function index(
        Request $request,
        ControladorAccesoService $controladorAcceso,
        EstadoAmbienteService $estados
    )
    {
        $estados->actualizarEstados();
        $query = Ambiente::query();
        if (strtoupper((string) $request->user()?->rol?->nombre) === 'CONTROL_INGRESO') {
            $query->whereIn('id_ambiente', $controladorAcceso->ambientesFisicos((int) $request->user()->id_usuario));
        }

        if ($request->filled('estado')) {
            $estado = strtoupper($request->estado);
            $query->where('estado', $estado);
        }

        if ($request->filled('estado_administrativo')) {
            $estadoAdministrativo = strtoupper($request->estado_administrativo);
            $query->where('estado_administrativo', $estadoAdministrativo);
        }

        if ($request->filled('buscar')) {
            $buscar = $request->buscar;
            $like = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where(function ($q) use ($buscar, $like) {
                $q->where('nombre', $like, "%{$buscar}%")
                  ->orWhere('codigo', $like, "%{$buscar}%")
                  ->orWhere('ubicacion', $like, "%{$buscar}%");
            });
        }

        if ($request->filled('capacidad_min') && is_numeric($request->capacidad_min)) {
            $query->where('capacidad', '>=', max(1, (int) $request->capacidad_min));
        }

        return response()->json($query->orderBy('nombre')->get());
    }

    public function store(Request $request, EstadoAmbienteService $estados)
    {
        $data = $request->validate([
            'codigo'    => 'required|string|max:30|unique:ambiente,codigo',
            'nombre'    => 'required|string|max:100',
            'ubicacion' => 'nullable|string|max:150',
            'capacidad' => 'required|integer|min:1',
            'estado'    => 'sometimes|required|in:DISPONIBLE,NO_DISPONIBLE,disponible,no_disponible',
            'estado_administrativo' => 'sometimes|required|in:DISPONIBLE,NO_DISPONIBLE,disponible,no_disponible',
        ]);

        $estadoAdministrativo = strtoupper(
            $data['estado_administrativo'] ?? $data['estado'] ?? 'DISPONIBLE'
        );
        unset($data['estado']);
        $data['estado_administrativo'] = $estadoAdministrativo;
        $data['estado'] = $estadoAdministrativo === 'NO_DISPONIBLE'
            ? 'NO_DISPONIBLE'
            : 'DISPONIBLE';

        $ambiente = Ambiente::create($data);

        return response()->json($estados->actualizarEstado((int) $ambiente->id_ambiente), 201);
    }

    public function show(
        Request $request,
        string $id,
        ControladorAccesoService $controladorAcceso,
        EstadoAmbienteService $estados
    )
    {
        $ambiente = Ambiente::findOrFail($id);
        if (strtoupper((string) $request->user()?->rol?->nombre) === 'CONTROL_INGRESO'
            && !$controladorAcceso->ambientesFisicos((int) $request->user()->id_usuario)
                ->where('id_ambiente', $id)
                ->exists()) {
            return response()->json(['message' => 'No tiene permisos para consultar este ambiente.'], 403);
        }

        return response()->json($estados->actualizarEstado((int) $ambiente->id_ambiente));
    }

    public function update(Request $request, string $id, EstadoAmbienteService $estados)
    {
        $ambiente = Ambiente::findOrFail($id);

        $data = $request->validate([
            'codigo'    => "sometimes|required|string|max:30|unique:ambiente,codigo,{$id},id_ambiente",
            'nombre'    => 'sometimes|required|string|max:100',
            'ubicacion' => 'nullable|string|max:150',
            'capacidad' => 'sometimes|required|integer|min:1',
            'estado'    => 'sometimes|required|in:DISPONIBLE,NO_DISPONIBLE,disponible,no_disponible',
            'estado_administrativo' => 'sometimes|required|in:DISPONIBLE,NO_DISPONIBLE,disponible,no_disponible',
        ]);

        $estadoAdministrativo = $data['estado_administrativo'] ?? $data['estado'] ?? null;
        unset($data['estado']);
        if ($estadoAdministrativo !== null) {
            $estadoAdministrativo = strtoupper($estadoAdministrativo);
            $data['estado_administrativo'] = $estadoAdministrativo;
            $data['estado'] = $estadoAdministrativo === 'NO_DISPONIBLE'
                ? 'NO_DISPONIBLE'
                : 'DISPONIBLE';
        }

        DB::transaction(function () use ($id, $data) {
            $ambiente = Ambiente::query()->whereKey($id)->lockForUpdate()->firstOrFail();
            $ambiente->update($data);
        });

        return response()->json($estados->actualizarEstado((int) $ambiente->id_ambiente));
    }

    public function destroy(string $id)
    {
        Ambiente::findOrFail($id)->delete();

        return response()->json(['message' => 'Ambiente eliminado.']);
    }
}
