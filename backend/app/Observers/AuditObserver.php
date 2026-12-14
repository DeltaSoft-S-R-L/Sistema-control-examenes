<?php

namespace App\Observers;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class AuditObserver
{
    public function created(Model $model): void
    {
        $this->registrar($model, 'CREADO', [
            'atributos' => $this->datosSeguros($model->getAttributes()),
        ]);
    }

    public function updated(Model $model): void
    {
        $cambios = $model->getChanges();
        $anteriores = [];
        foreach (array_keys($cambios) as $campo) {
            $anteriores[$campo] = $model->getRawOriginal($campo);
        }

        $this->registrar($model, 'ACTUALIZADO', [
            'anteriores' => $this->datosSeguros($anteriores),
            'cambios' => $this->datosSeguros($cambios),
        ]);
    }

    public function deleted(Model $model): void
    {
        $this->registrar($model, 'ELIMINADO', [
            'atributos' => $this->datosSeguros($model->getAttributes()),
        ]);
    }

    private function registrar(
        Model $model,
        string $accion,
        array $informacion
    ): void {
        $idUsuario = Auth::guard('sanctum')->id() ?? request()->user()?->id_usuario ?? Auth::id();

        AuditLog::create([
            'id_usuario' => $idUsuario,
            'accion' => $accion,
            'entidad' => $model->getTable(),
            'id_registro' => (string) $model->getKey(),
            'fecha_hora' => now(),
            'informacion' => [
                'modelo' => get_class($model),
                ...$informacion,
            ],
        ]);
    }

    private function datosSeguros(array $datos): array
    {
        $seguros = [];
        foreach ($datos as $campo => $valor) {
            if (preg_match('/password|token|secret|remember|foto|archivo|path/i', (string) $campo)) continue;
            $seguros[$campo] = is_array($valor) ? $this->datosSeguros($valor) : $valor;
        }
        return $seguros;
    }
}
