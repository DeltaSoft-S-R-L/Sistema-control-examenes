<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Incidencia extends Model
{
    protected $table = 'incidencia';
    protected $primaryKey = 'id_incidencia';
    public $timestamps = false;

    protected $fillable = ['id_estudiante', 'id_examen', 'id_asignacion_ambiente', 'id_usuario', 'tipo', 'descripcion', 'autorizado_por', 'fecha_hora'];
    protected $casts = ['fecha_hora' => 'datetime', 'resuelto_at' => 'datetime'];

    public function estudiante()
    {
        return $this->belongsTo(Estudiante::class, 'id_estudiante', 'id_estudiante');
    }

    public function examen()
    {
        return $this->belongsTo(Examen::class, 'id_examen', 'id_examen')->withTrashed();
    }

    public function asignacionAmbiente()
    {
        return $this->belongsTo(
            AsignacionAmbiente::class,
            'id_asignacion_ambiente',
            'id_asignacion_ambiente'
        );
    }

    public function usuario()
    {
        return $this->belongsTo(Usuario::class, 'id_usuario', 'id_usuario');
    }
}
