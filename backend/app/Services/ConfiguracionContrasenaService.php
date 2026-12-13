<?php

namespace App\Services;

use App\Models\Usuario;
use App\Utilities\PasswordHasher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class ConfiguracionContrasenaService
{
    public function crearEnlace(Usuario $usuario): ?string
    {
        $transporte = config('mail.mailers.' . config('mail.default') . '.transport');
        if (!$this->puedeConfigurar($usuario) || in_array($transporte, ['log', 'failover', 'roundrobin'], true)) {
            return null;
        }

        $token = $usuario->getKey() . '.' . Str::random(64);

        DB::table('password_setup_tokens')
            ->where('id_usuario', $usuario->getKey())
            ->where('expires_at', '<=', now())
            ->delete();

        DB::table('password_setup_tokens')->insert([
            'id_usuario' => $usuario->getKey(),
            'token_hash' => $this->hashToken($usuario, $token),
            'expires_at' => now()->addMinutes(30),
            'created_at' => now(),
        ]);

        return rtrim(config('app.frontend_url'), '/') . '/configurar-contrasena#token=' . urlencode($token);
    }

    public function esValido(string $token): bool
    {
        $usuario = Usuario::find(explode('.', $token, 2)[0]);

        return $usuario !== null && $this->tieneTokenVigente($usuario, $token);
    }

    public function configurar(string $token, string $password): bool
    {
        return DB::transaction(function () use ($token, $password) {
            $usuario = Usuario::query()->lockForUpdate()->find(explode('.', $token, 2)[0]);
            if (!$usuario || !$this->tieneTokenVigente($usuario, $token)) {
                return false;
            }

            $usuario->update(['password_hash' => PasswordHasher::hash($password)]);
            $usuario->tokens()->delete();
            if (Schema::hasTable('sessions')) {
                DB::table('sessions')->where('user_id', $usuario->getKey())->delete();
            }
            DB::table('password_setup_tokens')->where('id_usuario', $usuario->getKey())->delete();

            return true;
        });
    }

    private function tieneTokenVigente(Usuario $usuario, string $token): bool
    {
        return $this->puedeConfigurar($usuario)
            && DB::table('password_setup_tokens')
                ->where('id_usuario', $usuario->getKey())
                ->where('token_hash', $this->hashToken($usuario, $token))
                ->where('expires_at', '>', now())
                ->exists();
    }

    private function puedeConfigurar(Usuario $usuario): bool
    {
        return $usuario->is_active
            && in_array($usuario->rolCanonico(), ['ADMINISTRADOR', 'DOCENTE', 'CONTROL_INGRESO'], true);
    }

    private function hashToken(Usuario $usuario, string $token): string
    {
        return hash_hmac('sha256', json_encode([
            $token, $usuario->correo, $usuario->password_hash, $usuario->rolCanonico(),
        ], JSON_THROW_ON_ERROR), config('app.key'));
    }
}
