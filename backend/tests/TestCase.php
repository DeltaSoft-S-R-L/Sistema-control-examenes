<?php

namespace Tests;

use App\Models\Estudiante;
use App\Models\EstudianteFoto;
use App\Models\Ambiente;
use App\Models\AsignacionAmbiente;
use App\Models\ControladorExamen;
use App\Models\Examen;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function crearFotoAprobadaParaEstudiante(Estudiante $estudiante): EstudianteFoto
    {
        return EstudianteFoto::create([
            'id_estudiante' => $estudiante->id_estudiante,
            'cloudinary_public_id' => 'tests/estudiante-' . $estudiante->id_estudiante . '-foto-aprobada',
            'cloudinary_type' => 'local',
            'estado_validacion' => 'aprobada',
        ]);
    }

    protected function asignarControladorDePrueba(
        Usuario $controlador,
        Examen $examen,
        ?AsignacionAmbiente $asignacion = null
    ): AsignacionAmbiente {
        $asignacion ??= AsignacionAmbiente::query()
            ->where('id_examen', $examen->id_examen)
            ->first();

        if (!$asignacion) {
            $ambiente = Ambiente::create([
                'codigo' => "TST-{$examen->id_examen}-{$controlador->id_usuario}",
                'nombre' => "Sala de prueba {$examen->id_examen}",
                'capacidad' => 30,
                'estado' => 'DISPONIBLE',
            ]);
            $asignacion = AsignacionAmbiente::create([
                'id_examen' => $examen->id_examen,
                'id_ambiente' => $ambiente->id_ambiente,
            ]);
        }

        ControladorExamen::firstOrCreate([
            'id_examen' => $examen->id_examen,
            'id_usuario' => $controlador->id_usuario,
            'id_asignacion_ambiente' => $asignacion->id_asignacion_ambiente,
        ]);

        return $asignacion;
    }
}
