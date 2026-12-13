<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Rol extends Model
{
    private const ALIAS = [
        'ADMIN' => 'ADMINISTRADOR',
        'CONTROL' => 'CONTROL_INGRESO',
        'PERSONAL_CONTROL' => 'CONTROL_INGRESO',
        'OPERADOR' => 'CONTROL_INGRESO',
    ];

    public static function canonico(?string $nombre): string
    {
        $nombre = strtoupper(trim((string) $nombre));

        return self::ALIAS[$nombre] ?? $nombre;
    }

    protected $table = 'rol';
    protected $primaryKey = 'id_rol';
    public $timestamps = false;

    protected $fillable = [
        'nombre',
        'descripcion',
    ];

    public function usuarios()
    {
        return $this->hasMany(Usuario::class, 'id_rol', 'id_rol');
    }

    public function permisos()
    {
        return $this->belongsToMany(
            Permiso::class,
            'rol_permiso',
            'id_rol',
            'id_permiso'
        );
    }
}
