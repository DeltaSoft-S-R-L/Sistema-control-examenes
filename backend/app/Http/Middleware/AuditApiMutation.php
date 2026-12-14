<?php

namespace App\Http\Middleware;

use App\Models\AuditLog;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class AuditApiMutation
{
    public function handle(Request $request, Closure $next): Response
    {
        if (!$request->isMethod('post') && !$request->isMethod('put') && !$request->isMethod('patch') && !$request->isMethod('delete')) {
            return $next($request);
        }

        $usuario = $request->user();
        $ultimoId = (int) AuditLog::max('id_audit_log');
        $response = $next($request);

        if ($response->getStatusCode() < 400 && $usuario) {
            $hayAuditoriaEspecifica = AuditLog::where('id_usuario', $usuario->id_usuario)
                ->where('id_audit_log', '>', $ultimoId)
                ->exists();

            if (!$hayAuditoriaEspecifica) {
                AuditLog::create([
                    'id_usuario' => $usuario->id_usuario,
                    'accion' => 'OPERACION_API',
                    'entidad' => 'api',
                    'id_registro' => null,
                    'fecha_hora' => now(),
                    'informacion' => [
                        'metodo_http' => strtoupper($request->method()),
                        'ruta' => $request->route()?->uri() ?? $request->path(),
                        'codigo_respuesta' => $response->getStatusCode(),
                    ],
                ]);
            }
        }

        return $response;
    }
}
