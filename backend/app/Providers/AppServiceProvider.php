<?php

namespace App\Providers;

use App\Models\NormaExamen;
use App\Observers\AuditObserver;
use App\Observers\NormaExamenObserver;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
    }

    public function boot(): void
    {
        $modelosAuditables = [
            \App\Models\Usuario::class,
            \App\Models\Estudiante::class,
            \App\Models\Asignatura::class,
            \App\Models\Examen::class,
            \App\Models\Ambiente::class,
            \App\Models\Habilitacion::class,
            \App\Models\Ingreso::class,
            \App\Models\Incidencia::class,
            \App\Models\AsignacionAmbiente::class,
            \App\Models\Carrera::class,
            \App\Models\Facultad::class,
            \App\Models\ControladorExamen::class,
            \App\Models\DocenteControlador::class,
            \App\Models\EstudianteFoto::class,
            \App\Models\Expulsion::class,
            \App\Models\IntentoIngreso::class,
            \App\Models\ReglaExamen::class,
            \App\Models\ReglaIndividual::class,
            \App\Models\Rol::class,
            \App\Models\Permiso::class,
            \App\Models\RolPermiso::class,
        ];

        foreach ($modelosAuditables as $modelo) {
            if (class_exists($modelo)) {
                $modelo::observe(AuditObserver::class);
            }
        }

        if (class_exists(NormaExamen::class)) {
            NormaExamen::observe(NormaExamenObserver::class);
        }
    }
}
