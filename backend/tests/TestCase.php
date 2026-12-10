<?php

namespace Tests;

use App\Models\Estudiante;
use App\Models\EstudianteFoto;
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
}
