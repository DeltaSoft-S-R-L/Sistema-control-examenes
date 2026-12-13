<?php

namespace App\Services;

use App\Models\Usuario;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AsignacionMateriasDocenteService
{
    public const REGLAS_DE_PARES = [
        'materias.*.id_carrera' => ['required', 'integer', 'exists:carrera,id_carrera'],
        'materias.*.id_asignatura' => ['required', 'integer', 'exists:asignatura,id_asignatura'],
    ];

    public function reemplazar(Usuario $usuario, array $seleccion): int
    {
        $materias = collect($seleccion)
            ->map(fn ($materia) => [
                'id_carrera' => (int) $materia['id_carrera'],
                'id_asignatura' => (int) $materia['id_asignatura'],
            ])
            ->unique(fn ($materia) => $materia['id_carrera'] . ':' . $materia['id_asignatura'])
            ->values();

        foreach ($materias as $materia) {
            $existe = DB::table('carrera_asignatura')
                ->where('id_carrera', $materia['id_carrera'])
                ->where('id_asignatura', $materia['id_asignatura'])
                ->exists();

            if (!$existe) {
                throw ValidationException::withMessages([
                    'materias' => 'Una de las materias no pertenece a la carrera indicada.',
                ]);
            }
        }

        DB::transaction(function () use ($usuario, $materias) {
            DB::table('docente_asignatura')
                ->where('id_usuario', $usuario->id_usuario)
                ->delete();

            if ($materias->isNotEmpty()) {
                DB::table('docente_asignatura')->insert(
                    $materias->map(fn ($materia) => [
                        'id_usuario' => $usuario->id_usuario,
                        'id_carrera' => $materia['id_carrera'],
                        'id_asignatura' => $materia['id_asignatura'],
                        'fecha_asignacion' => now(),
                    ])->all()
                );
            }
        });

        return $materias->count();
    }
}
