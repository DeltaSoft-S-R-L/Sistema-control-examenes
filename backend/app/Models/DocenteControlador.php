<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;

class DocenteControlador extends Pivot
{
    protected $table = 'docente_controlador';
    public $timestamps = false;
    protected $fillable = ['id_docente', 'id_controlador'];
}
