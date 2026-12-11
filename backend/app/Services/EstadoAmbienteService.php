<?php

namespace App\Services;

use App\Models\Ambiente;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class EstadoAmbienteService
{
    public function actualizarEstados(): int
    {
        return DB::transaction(function () {
            $ahora = CarbonImmutable::now($this->zonaHoraria());
            $ocupados = $this->ambientesOcupados($ahora);
            $actualizados = 0;

            $ambientes = Ambiente::query()
                ->orderBy('id_ambiente')
                ->lockForUpdate()
                ->get();

            foreach ($ambientes as $ambiente) {
                if ($this->aplicarEstadoEfectivo($ambiente, $ocupados)) {
                    $actualizados++;
                }
            }

            return $actualizados;
        }, 3);
    }

    public function actualizarEstado(int $idAmbiente): Ambiente
    {
        return DB::transaction(function () use ($idAmbiente) {
            $ambiente = Ambiente::query()
                ->whereKey($idAmbiente)
                ->lockForUpdate()
                ->firstOrFail();
            $ocupados = $this->ambientesOcupados(CarbonImmutable::now($this->zonaHoraria()));
            $this->aplicarEstadoEfectivo($ambiente, $ocupados);

            return $ambiente->fresh();
        }, 3);
    }

    private function ambientesOcupados(CarbonImmutable $ahora): array
    {
        $desde = $ahora->subDay()->toDateString();
        $hastaExclusivo = $ahora->startOfDay()->addDay()->toDateString();
        $asignaciones = DB::table('asignacion_ambiente as aa')
            ->join('examen as e', 'e.id_examen', '=', 'aa.id_examen')
            ->where('e.fecha', '>=', $desde)
            ->where('e.fecha', '<', $hastaExclusivo)
            ->whereNull('e.deleted_at')
            ->whereIn(DB::raw('UPPER(e.estado)'), ['PROGRAMADO', 'EN_CURSO'])
            ->get([
                'aa.id_ambiente',
                'e.fecha',
                'e.hora_inicio',
                'e.duracion_minutos',
            ]);

        $ocupados = [];
        foreach ($asignaciones as $asignacion) {
            $inicio = CarbonImmutable::parse(
                substr((string) $asignacion->fecha, 0, 10).' '.$asignacion->hora_inicio,
                $this->zonaHoraria()
            );
            $fin = $inicio->addMinutes((int) $asignacion->duracion_minutos);

            if ($ahora->gte($inicio) && $ahora->lt($fin)) {
                $ocupados[(int) $asignacion->id_ambiente] = true;
            }
        }

        return $ocupados;
    }

    private function aplicarEstadoEfectivo(Ambiente $ambiente, array $ocupados): bool
    {
        $administrativo = strtoupper(trim((string) ($ambiente->estado_administrativo ?: 'DISPONIBLE')));
        $estadoEfectivo = $administrativo === 'NO_DISPONIBLE'
            ? 'NO_DISPONIBLE'
            : (isset($ocupados[(int) $ambiente->id_ambiente]) ? 'OCUPADO' : 'DISPONIBLE');

        if (strtoupper((string) $ambiente->estado) === $estadoEfectivo) {
            return false;
        }

        $ambiente->forceFill(['estado' => $estadoEfectivo])->save();

        return true;
    }

    private function zonaHoraria(): string
    {
        return (string) config('app.exam_timezone', 'America/La_Paz');
    }
}
