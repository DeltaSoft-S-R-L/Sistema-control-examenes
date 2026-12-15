<?php

use App\Http\Controllers\Api\AmbienteController;
use App\Http\Controllers\Api\AsignaturaController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CarreraController;
use App\Http\Controllers\Api\ConfirmacionRegistroController;
use App\Http\Controllers\Api\PasswordSetupController;
use App\Http\Controllers\Api\EstudianteController;
use App\Http\Controllers\Api\ExamenController;
use App\Http\Controllers\Api\ExamenControladorController;
use App\Http\Controllers\Api\FacultadController;
use App\Http\Controllers\Api\HabilitacionController;
use App\Http\Controllers\Api\IncidenciaController;
use App\Http\Controllers\Api\IngresoController;
use App\Http\Controllers\Api\UsuarioController;
use App\Http\Controllers\Api\VerificacionController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\DocenteAsignaturaController;
use App\Models\Rol;
use App\Http\Controllers\Api\NormaController;
use App\Http\Controllers\Api\PerfilEstudianteController;
use App\Http\Controllers\Api\EstudianteFotoController;
use App\Http\Controllers\Api\ReporteController;
use App\Http\Controllers\Api\ControladorPersonalController;
use App\Http\Controllers\Api\AdminAuditLogController;

/*
|--------------------------------------------------------------------------
| API Routes — Sistema de Control de Exámenes
|--------------------------------------------------------------------------
*/

// Health check (público)
Route::get('/health', fn () => response()->json([
    'status'  => 'ok',
    'service' => 'sistema-control-examenes',
    'version' => '1.0.0',
]));

// Autenticación (público)
Route::post('/login', [AuthController::class, 'login']);
Route::middleware('throttle:10,1')->group(function () {
    Route::post('/configurar-contrasena/verificar', [PasswordSetupController::class, 'verificar']);
    Route::post('/configurar-contrasena', [PasswordSetupController::class, 'configurar']);
});

// Las fotos locales se entregan con enlaces temporales firmados; el archivo
// permanece en almacenamiento privado y no requiere exponerlo como recurso público.
Route::get('/estudiante/foto/{id_estudiante}/archivo', [EstudianteFotoController::class, 'archivo'])
    ->middleware('signed')
    ->name('estudiante.foto.archivo');

// Rutas protegidas con Sanctum y verificación de cuenta activa
Route::middleware(['auth:sanctum', 'active', 'audit.mutations'])->group(function () {

    // Sesión
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);
    // Perfil académico del estudiante autenticado
Route::get('/estudiante/perfil', [
    PerfilEstudianteController::class,
    'mostrar'
])->middleware('role:ESTUDIANTE');
Route::get('/estudiante/examenes', [
    PerfilEstudianteController::class,
    'misExamenes'
])->middleware('role:ESTUDIANTE');
Route::get('/estudiante/examenes/{id}', [
    PerfilEstudianteController::class,
    'detalleExamen'
])->middleware('role:ESTUDIANTE');
Route::get('/estudiante/qr', [
    PerfilEstudianteController::class,
    'generarQr'
])->middleware('role:ESTUDIANTE');
// Estado de la fotografía del estudiante autenticado
Route::get('/estudiante/foto', [
    EstudianteFotoController::class,
    'mostrar'
])->middleware('role:ESTUDIANTE');
Route::post('/estudiante/foto', [EstudianteFotoController::class, 'subir'])
    ->middleware('role:ESTUDIANTE');

    // Materias del docente autenticado
Route::get('/docente/mis-materias', [
    DocenteAsignaturaController::class,
    'misMaterias'
]);

    /*
    |--------------------------------------------------------------------------
    | Usuarios
    |--------------------------------------------------------------------------
    */
    Route::middleware('permission:GESTIONAR_USUARIOS')->group(function () {
        Route::get('/roles', fn () => response()->json(
            Rol::query()->where('nombre', '<>', 'ESTUDIANTE')->orderBy('id_rol')->get(['id_rol', 'nombre'])
        ));
        Route::get('/usuarios', [UsuarioController::class, 'index']);
        Route::post('/usuarios', [UsuarioController::class, 'store']);
        Route::get('/usuarios/{id}', [UsuarioController::class, 'show']);
        Route::put('/usuarios/{usuario}', [UsuarioController::class, 'update']);
        Route::delete('/usuarios/{id}', [UsuarioController::class, 'destroy']);

        // Asignación de materias a docentes
        Route::get('/usuarios/{usuario}/materias', [DocenteAsignaturaController::class, 'index']);
        Route::put('/usuarios/{usuario}/materias', [DocenteAsignaturaController::class, 'update']);

        // Revocación de acceso de usuarios
        Route::match(['patch', 'post'], '/usuarios/{id}/revocar', [UsuarioController::class, 'revocar']);

        // Reporte administrativo de asignaciones docentes por carrera.
        Route::get('/reportes/docentes', [\App\Http\Controllers\Api\ReporteDocentesController::class, 'index']);
    });

    Route::middleware('role:ADMINISTRADOR,DOCENTE')->get('/controladores', [ControladorPersonalController::class, 'index']);
    Route::post('/cuentas/{id}/reenviar-confirmacion', ConfirmacionRegistroController::class)
        ->whereNumber('id')
        ->middleware(['role:ADMINISTRADOR,DOCENTE', 'throttle:6,1']);
    Route::middleware('role:ADMINISTRADOR')->get('/controladores/examenes', [ExamenControladorController::class, 'examenesGestionables']);
    Route::middleware('role:ADMINISTRADOR')->get('/admin/audit-logs', [AdminAuditLogController::class, 'index']);
    Route::middleware('role:DOCENTE')->group(function () {
        Route::post('/docente/controladores', [ControladorPersonalController::class, 'store']);
        Route::patch('/docente/controladores/{id}', [ControladorPersonalController::class, 'update']);
        Route::delete('/docente/controladores/{id}', [ControladorPersonalController::class, 'destroy']);
    });

    Route::post('/habilitaciones/sincronizar', [HabilitacionController::class, 'sincronizarOffline'])
        ->middleware('role:DOCENTE,CONTROL_INGRESO');

    /*
    |--------------------------------------------------------------------------
    | Estudiantes
    |--------------------------------------------------------------------------
    */
    Route::get('/estudiantes', [EstudianteController::class, 'index']);
    Route::get('/estudiantes/{id}/qr', [EstudianteController::class, 'generarQr'])
        ->middleware('role:ADMINISTRADOR');
    Route::get('/estudiantes/{estudiante}', [EstudianteController::class, 'show']);

    // La verificación es de solo lectura; importar vuelve a validar al confirmar.
    Route::post('/estudiantes/importar/verificar', [EstudianteController::class, 'verificarImportacion']);

    // El controlador autoriza ADMINISTRADOR o DOCENTE y limita al docente
    // a las materias que tiene asignadas.
    Route::post('/estudiantes/importar', [EstudianteController::class, 'importar']);

    Route::middleware('permission:GESTIONAR_ESTUDIANTES')->group(function () {
        Route::post('/estudiantes', [EstudianteController::class, 'store']);
        Route::put('/estudiantes/{estudiante}', [EstudianteController::class, 'update']);
        Route::patch('/estudiantes/{estudiante}', [EstudianteController::class, 'update']);
        Route::delete('/estudiantes/{estudiante}', [EstudianteController::class, 'destroy']);
    });

    /*
    |--------------------------------------------------------------------------
    | Estructura académica
    |--------------------------------------------------------------------------
    */
    Route::get('/facultades', [FacultadController::class, 'index']);
    Route::get('/facultades/{facultade}', [FacultadController::class, 'show']);

    Route::get('/carreras', [CarreraController::class, 'index']);
    Route::get('/carreras/{carrera}', [CarreraController::class, 'show']);

    Route::get('/asignaturas', [AsignaturaController::class, 'index']);
    Route::get('/asignaturas/{asignatura}', [AsignaturaController::class, 'show']);

    Route::middleware('permission:GESTIONAR_ASIGNATURAS')->group(function () {
        Route::post('/facultades', [FacultadController::class, 'store']);
        Route::put('/facultades/{facultade}', [FacultadController::class, 'update']);
        Route::patch('/facultades/{facultade}', [FacultadController::class, 'update']);
        Route::delete('/facultades/{facultade}', [FacultadController::class, 'destroy']);

        Route::post('/carreras', [CarreraController::class, 'store']);
        Route::put('/carreras/{carrera}', [CarreraController::class, 'update']);
        Route::patch('/carreras/{carrera}', [CarreraController::class, 'update']);
        Route::delete('/carreras/{carrera}', [CarreraController::class, 'destroy']);

        Route::post('/asignaturas', [AsignaturaController::class, 'store']);
        Route::put('/asignaturas/{asignatura}', [AsignaturaController::class, 'update']);
        Route::patch('/asignaturas/{asignatura}', [AsignaturaController::class, 'update']);
        Route::delete('/asignaturas/{asignatura}', [AsignaturaController::class, 'destroy']);
    });

    /*
    |--------------------------------------------------------------------------
    | Exámenes
    |--------------------------------------------------------------------------
    */
    Route::middleware('role:DOCENTE,CONTROL_INGRESO')->group(function () {
        Route::get('/examenes', [ExamenController::class, 'index']);
        Route::get('/examenes/{examene}', [ExamenController::class, 'show']);
        Route::get('/examenes/{id}/normas', [NormaController::class, 'index']);
    });

    Route::get('/examenes/{id}/auditoria', [ExamenController::class, 'auditoria'])
        ->middleware('role:DOCENTE');

    Route::middleware('role:DOCENTE,ADMINISTRADOR')->group(function () {
        Route::get('/examenes/{examen}/controladores/candidatos', [ExamenControladorController::class, 'candidatos']);
        Route::get('/examenes/{examen}/controladores', [ExamenControladorController::class, 'index']);
        Route::post('/examenes/{examen}/controladores', [ExamenControladorController::class, 'store']);
        Route::patch('/examenes/{examen}/controladores/{controlador}', [ExamenControladorController::class, 'update']);
        Route::delete('/examenes/{examen}/controladores/{controlador}', [ExamenControladorController::class, 'destroy']);
    });

    Route::middleware('role:DOCENTE')->group(function () {
        Route::post('/examenes/{id}/normas', [NormaController::class, 'store']);
        Route::delete('/examenes/{id}/normas/{id_norma}', [NormaController::class, 'destroy']);
        Route::post('/examenes', [ExamenController::class, 'store']);
        Route::put('/examenes/{examene}', [ExamenController::class, 'update']);
        Route::patch('/examenes/{examene}', [ExamenController::class, 'update']);
        Route::delete('/examenes/{examene}', [ExamenController::class, 'destroy']);
    });

    /*
    |--------------------------------------------------------------------------
    | Ambientes
    |--------------------------------------------------------------------------
    */
    Route::get('/ambientes', [AmbienteController::class, 'index']);
    Route::get('/ambientes/{ambiente}', [AmbienteController::class, 'show']);

    Route::middleware('permission:GESTIONAR_AMBIENTES')->group(function () {
        Route::post('/ambientes', [AmbienteController::class, 'store']);
        Route::put('/ambientes/{ambiente}', [AmbienteController::class, 'update']);
        Route::patch('/ambientes/{ambiente}', [AmbienteController::class, 'update']);
        Route::delete('/ambientes/{ambiente}', [AmbienteController::class, 'destroy']);
    });

    /*
    |--------------------------------------------------------------------------
    | Habilitaciones
    |--------------------------------------------------------------------------
    */
    Route::middleware('role:DOCENTE')->group(function () {
        Route::match(['get', 'post'], '/examenes/{examen}/distribucion-aulas', [HabilitacionController::class, 'distribuirAulas']);
        Route::get('/habilitaciones/{habilitacione}', [HabilitacionController::class, 'show']);
        // El controlador limita al docente a sus materias y carreras asignadas.
        Route::patch('/habilitaciones/{habilitacione}', [HabilitacionController::class, 'update']);
        Route::post('/habilitaciones/{id}/autorizacion-excepcional', [HabilitacionController::class, 'autorizarExcepcion']);
        Route::post('/habilitaciones', [HabilitacionController::class, 'store'])
            ->middleware('habilitaciones');
        Route::post('/habilitaciones/masiva', [HabilitacionController::class, 'storeMasiva'])
            ->middleware('habilitaciones');
    });

    Route::get('/habilitaciones', [HabilitacionController::class, 'index'])
        ->middleware('role:DOCENTE,CONTROL_INGRESO');

    // Consulta del motivo de inhabilitación por estudiante y examen 
    Route::get('/examenes/{examen}/estudiantes/{estudiante}/inhabilitacion', [HabilitacionController::class, 'consultarMotivo'])
        ->middleware('role:DOCENTE,CONTROL_INGRESO');

    Route::middleware(['role:DOCENTE', 'permission:GESTIONAR_HABILITACIONES'])->group(function () {
        Route::put('/habilitaciones/{habilitacione}', [HabilitacionController::class, 'update']);
        Route::delete('/habilitaciones/{habilitacione}', [HabilitacionController::class, 'destroy']);
    });
    /*
    |--------------------------------------------------------------------------
    | Control de ingreso
    |--------------------------------------------------------------------------
    */
    Route::middleware('role:CONTROL_INGRESO,DOCENTE')->group(function () {
        Route::get('/ingresos', [IngresoController::class, 'index']);
        Route::get('/ingresos/{ingreso}', [IngresoController::class, 'show']);
        Route::post('/ingresos/confirmar', [IngresoController::class, 'store']);
        Route::post('/ingresos', [IngresoController::class, 'store']);
        Route::put('/ingresos/{ingreso}', [IngresoController::class, 'update']);
        Route::patch('/ingresos/{ingreso}', [IngresoController::class, 'update']);
        Route::delete('/ingresos/{ingreso}', [IngresoController::class, 'destroy']);
    });
    /*
    |--------------------------------------------------------------------------
    | Incidencias
    |--------------------------------------------------------------------------
    */
    Route::middleware('role:DOCENTE,CONTROL_INGRESO')->group(function () {
        Route::get('/incidencias', [IncidenciaController::class, 'index']);
        Route::get('/incidencias/{incidencia}', [IncidenciaController::class, 'show']);
    });

    Route::middleware('role:DOCENTE,CONTROL_INGRESO')->group(function () {
        Route::get('/reportes/general', [ReporteController::class, 'general']);
        Route::get('/reportes/examenes', [ReporteController::class, 'examenes']);
        Route::get('/reportes/examenes/{id}/asistencia', [ReporteController::class, 'asistencia']);
        Route::get('/reportes/examenes/{id}/intentos', [ReporteController::class, 'intentos']);
    });

    Route::middleware(['auth:sanctum', 'role:DOCENTE,CONTROL_INGRESO'])->group(function () {
        Route::post('/examenes/{examen}/expulsiones', [IncidenciaController::class, 'registrarExpulsion']);
        Route::post('/incidencias/expulsion', [IncidenciaController::class, 'registrarExpulsion']);
    });

    Route::middleware(['role:DOCENTE,CONTROL_INGRESO', 'incidencias'])->group(function () {
        Route::post('/incidencias/cambio-ambiente', [IncidenciaController::class, 'registrarCambioAmbiente']);
        Route::post('/incidencias', [IncidenciaController::class, 'store']);
    });
    Route::post('/incidencias/{id}/resolucion', [IncidenciaController::class, 'resolver'])
        ->middleware('role:DOCENTE');

    Route::middleware(['role:DOCENTE,CONTROL_INGRESO', 'permission:REGISTRAR_INCIDENCIAS'])->group(function () {
        Route::put('/incidencias/{incidencia}', [IncidenciaController::class, 'update']);
        Route::patch('/incidencias/{incidencia}', [IncidenciaController::class, 'update']);
        Route::delete('/incidencias/{incidencia}', [IncidenciaController::class, 'destroy']);
    });
    /*
    |--------------------------------------------------------------------------
    | Verificación de Identidad (VER-01)
    |--------------------------------------------------------------------------
    */
    Route::post('/verificaciones/qr', [VerificacionController::class, 'verificarPorQr'])
        ->middleware(['role:CONTROL_INGRESO,DOCENTE', 'throttle:60,1']);
    Route::post('/verificaciones/suplantacion', [VerificacionController::class, 'registrarSuplantacion'])
        ->middleware(['role:CONTROL_INGRESO,DOCENTE', 'throttle:10,1']);
    Route::post('/verificaciones/documento', [VerificacionController::class, 'verificarPorDocumento'])
        ->middleware(['role:CONTROL_INGRESO,DOCENTE', 'throttle:60,1']);
    Route::post('/verificaciones/ambiente', [VerificacionController::class, 'verificarAmbiente'])
        ->middleware(['role:CONTROL_INGRESO', 'throttle:60,1']);
});
