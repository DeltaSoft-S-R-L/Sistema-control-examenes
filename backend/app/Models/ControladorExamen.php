<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ControladorExamen extends Model
{
    protected $table = 'controlador_examen';
    protected $primaryKey = 'id_controlador_examen';
    public $timestamps = false;

    protected $fillable = [
        'id_examen',
        'id_usuario',
        'id_asignacion_ambiente',
    ];

    public function examen()
    {
        return $this->belongsTo(Examen::class, 'id_examen', 'id_examen')->withTrashed();
    }

    public function usuario()
    {
        return $this->belongsTo(Usuario::class, 'id_usuario', 'id_usuario');
    }

    public function asignacionAmbiente()
    {
        return $this->belongsTo(
            AsignacionAmbiente::class,
            'id_asignacion_ambiente',
            'id_asignacion_ambiente'
        );
    }
}
