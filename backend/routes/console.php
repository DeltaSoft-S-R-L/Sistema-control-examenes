<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use App\Services\EstadoAmbienteService;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('ambientes:actualizar-estados', function (EstadoAmbienteService $estados) {
    $actualizados = $estados->actualizarEstados();
    $this->info("Estados efectivos actualizados: {$actualizados}.");
})->purpose('Actualiza ocupación efectiva de los ambientes según exámenes en curso');
