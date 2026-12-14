<?php

namespace App\Jobs;

use App\Models\Usuario;
use App\Services\ConfirmacionRegistroService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class EnviarConfirmacionRegistro implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $idUsuario) {}

    public function handle(ConfirmacionRegistroService $confirmacion): void
    {
        $usuario = Usuario::query()->find($this->idUsuario);

        if ($usuario?->estado === 'ACTIVO') {
            $confirmacion->enviar($usuario);
        }
    }
}
