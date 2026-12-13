<?php

namespace App\Services;

use App\Mail\ConfirmacionRegistroMail;
use App\Models\Usuario;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class ConfirmacionRegistroService
{
    public function __construct(private ConfiguracionContrasenaService $contrasena) {}

    public function enviarAlConfirmar(Usuario $usuario): void
    {
        $usuario->getConnection()->afterCommit(fn () => $this->enviar($usuario));
    }

    public function enviar(Usuario $usuario): bool
    {
        try {
            $enlace = $this->contrasena->crearEnlace($usuario);
            Mail::to($usuario->correo)->send(new ConfirmacionRegistroMail($usuario, $enlace));

            return true;
        } catch (Throwable $error) {
            Log::warning('No se pudo enviar la confirmación de registro.', [
                'id_usuario' => $usuario->getKey(),
                'tipo_error' => $error::class,
            ]);

            return false;
        }
    }
}
