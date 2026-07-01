<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\UsuarioController<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\UsuarioController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\PermisosController;
use App\Http\Controllers\RolController;
use App\Http\Controllers\ModuloController;
use App\Http\Controllers\FraccionamientoController;
use App\Models\Plan;
use App\Http\Controllers\EstatusLoteController;
use App\Http\Controllers\AccionesController;
use App\Http\Controllers\LoteController;
use App\Http\Controllers\AvisoController;
use App\Http\Controllers\LoteUsuarioController;
use App\Http\Controllers\ReporteController;
use App\Http\Controllers\SeguimientoReporteController;
use App\Http\Controllers\CPController;
use App\Http\Controllers\ResidenteController;
use App\Http\Controllers\PagoController;
use App\Http\Controllers\CargoController;
use App\Http\Controllers\ConceptoPagoController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\BitacoraController;
use App\Http\Controllers\TipoReporteController;
use App\Http\Controllers\PerfilController;
use App\Http\Controllers\NotificacionController;
use App\Http\Controllers\AlertaPanicoController;
use Illuminate\Support\Facades\Artisan;

// ============================================================================
// MIDDLEWARE DE INTERCEPCIÓN GLOBAL PARA CLOUDINARY
// ============================================================================
Route::matched(function () {
    app(\Illuminate\Contracts\Http\Kernel::class)->prependMiddleware(new class {
        public function handle($request, $next) {
            $response = $next($request);
            
            if ($response instanceof \Illuminate\Http\JsonResponse) {
                $data = json_encode($response->getData(), JSON_UNESCAPED_SLASHES);
                
                if (str_contains($data, '/storage/https://res.cloudinary.com')) {
                    $data = str_replace('https://fixly-back-6x75.onrender.com/storage/https://res.cloudinary.com', 'https://res.cloudinary.com', $data);
                    $data = str_replace('https://fixly-back.onrender.com/storage/https://res.cloudinary.com', 'https://res.cloudinary.com', $data);
                    $data = str_replace('/storage/https://res.cloudinary.com', 'https://res.cloudinary.com', $data);
                    $response->setData(json_decode($data));
                }
            }
            return $response;
        }
    });
});
// ============================================================================

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

// Usuarios
Route::apiResource('usuarios', UsuarioController::class)->middleware('auth:sanctum');

// Roles
Route::prefix('roles')->middleware('auth:sanctum')->group(function () {
    Route::get('/', [RolController::class, 'index']);
    Route::post('/', [RolController::class, 'store']);
    Route::get('/{id}', [RolController::class, 'show']);
    Route::put('/{id}', [RolController::class, 'update']);
    Route::delete('/{id}', [RolController::class, 'destroy']);
});

// Permisos
Route::prefix('permisos')->middleware('auth:sanctum')->group(function () {
    Route::get('/', [PermisosController::class, 'index']);
    Route::post('/', [PermisosController::class, 'store']);
    Route::get('/{id}', [PermisosController::class, 'show']);
    Route::put('/{id}', [PermisosController::class, 'update']);
    Route::delete('/{id}', [PermisosController::class, 'destroy']);
});

// Módulos
Route::prefix('modulos')->middleware('auth:sanctum')->group(function () {
    Route::get('/', [ModuloController::class, 'index']);
});

// Código postal
Route::get('/codigo-postal/{cp}', [CPController::class, 'buscar']);

// Registro y login
Route::prefix('auth')->group(function () {
    Route::post('/registro', [AuthController::class, 'registro']);
    Route::post('/login', [AuthController::class, 'login']);

    Route::get('/email/verify/{id}/{hash}', [AuthController::class, 'verifyEmail'])
        ->name('verification.verify');

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::post('/email/resend', [AuthController::class, 'resendVerification']);
        Route::get('/email/check', [AuthController::class, 'checkVerification']);
    });
});

// Fraccionamiento
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/fraccionamiento', [FraccionamientoController::class, 'show']);
    Route::put('/fraccionamiento', [FraccionamientoController::class, 'update']);
});

// Planes
Route::get('/planes', function() {
    return response()->json(Plan::all());
});

// Estatus del lote
Route::middleware('auth:sanctum')->group(function () {
    Route::apiResource('estatus-lote', EstatusLoteController::class);
});

// Acciones
Route::prefix('acciones')->middleware('auth:sanctum')->group(function () {
    Route::get('/', [AccionesController::class, 'index']);
    Route::post('/', [AccionesController::class, 'store']);
    Route::get('/{id}', [AccionesController::class, 'show']);
    Route::put('/{id}', [AccionesController::class, 'update']);
    Route::delete('/{id}', [AccionesController::class, 'destroy']);
});

// Lotes
Route::prefix('lotes')->middleware('auth:sanctum')->group(function () {
    Route::get('/', [LoteController::class, 'index']);
    Route::post('/', [LoteController::class, 'store']);
    Route::get('/{id}', [LoteController::class, 'show']);
    Route::put('/{id}', [LoteController::class, 'update']);
    Route::delete('/{id}', [LoteController::class, 'destroy']);
});

// Lotes-Usuarios
Route::prefix('lotes-usuarios')->middleware('auth:sanctum')->group(function () {
    Route::get('/', [LoteUsuarioController::class, 'index']);
    Route::post('/', [LoteUsuarioController::class, 'store']);
    Route::get('/{id}', [LoteUsuarioController::class, 'show']);
    Route::put('/{id}', [LoteUsuarioController::class, 'update']);
    Route::delete('/{id}', [LoteUsuarioController::class, 'destroy']);
});

// Avisos
Route::prefix('avisos')->middleware('auth:sanctum')->group(function () {
    Route::get('/', [AvisoController::class, 'index']);
    Route::post('/', [AvisoController::class, 'store']);
    Route::get('/{id}', [AvisoController::class, 'show']);
    Route::put('/{id}', [AvisoController::class, 'update']);
    Route::delete('/{id}', [AvisoController::class, 'destroy']);
});

// Reportes
Route::prefix('reportes')->middleware('auth:sanctum')->group(function () {
    Route::get('/', [ReporteController::class, 'index']);
    Route::post('/', [ReporteController::class, 'store']);
    Route::get('/{id}', [ReporteController::class, 'show']);
    Route::get('/lote/{id_lote}', [ReporteController::class, 'reportesPorLote']);
    Route::put('/{id}', [ReporteController::class, 'update']);
    Route::delete('/{id}', [ReporteController::class, 'destroy']);
});

// Seguimiento de reportes
Route::prefix('seguimiento-reporte')->middleware('auth:sanctum')->group(function () {
    Route::get('/', [SeguimientoReporteController::class, 'index']);
    Route::post('/', [SeguimientoReporteController::class, 'store']);
    Route::get('/{id}', [SeguimientoReporteController::class, 'show']);
    Route::put('/{id}', [SeguimientoReporteController::class, 'update']);
    Route::delete('/{id}', [SeguimientoReporteController::class, 'destroy']);
});

// Residentes
Route::prefix('residentes')->middleware('auth:sanctum')->group(function () {
    Route::get('/', [ResidenteController::class, 'index']);
    Route::post('/', [ResidenteController::class, 'store']);
    Route::get('/{id}', [ResidenteController::class, 'show']);
    Route::put('/{id}', [ResidenteController::class, 'update']);
    Route::delete('/{id}', [ResidenteController::class, 'destroy']);
    Route::get('/tipo_residente', [ResidenteController::class, 'tipo_residente']);
});

// Pagos (Conceptos)
Route::prefix('conceptos-pago')->middleware('auth:sanctum')->group(function () {
    Route::get('/', [ConceptoPagoController::class, 'index']);
    Route::post('/', [ConceptoPagoController::class, 'store']);
    Route::get('/{id}', [ConceptoPagoController::class, 'show']);
    Route::put('/{id}', [ConceptoPagoController::class, 'update']);
    Route::delete('/{id}', [ConceptoPagoController::class, 'destroy']);
    Route::get('/{id}/lotes-asignados', [ConceptoPagoController::class, 'getLotesAsignados']);
    Route::post('/{id}/asignar-lotes', [ConceptoPagoController::class, 'asignarLotes']);
});

// Cargos
Route::prefix('cargos')->middleware('auth:sanctum')->group(function () {
    Route::get('/', [CargoController::class, 'index']);
    Route::post('/', [CargoController::class, 'store']);
    Route::get('/{id}', [CargoController::class, 'show']);
    Route::put('/{id}', [CargoController::class, 'update']);
    Route::delete('/{id}', [CargoController::class, 'destroy']);
});

// Pagos (Registros)
Route::prefix('pagos')->middleware('auth:sanctum')->group(function () {
    Route::get('/', [PagoController::class, 'index']);
    Route::post('/', [PagoController::class, 'store']);
    Route::get('/{id}', [PagoController::class, 'show']);
    Route::put('/{id}', [PagoController::class, 'update']);
    Route::delete('/{id}', [PagoController::class, 'destroy']);
});

// Tipo de reporte
Route::prefix('tipo-reporte')->middleware('auth:sanctum')->group(function () {
    Route::get('/', [TipoReporteController::class, 'index']);
    Route::post('/', [TipoReporteController::class, 'store']);
    Route::get('/{id}', [TipoReporteController::class, 'show']);
    Route::put('/{id}', [TipoReporteController::class, 'update']);
    Route::delete('/{id}', [TipoReporteController::class, 'destroy']);
});

// Dashboard
Route::prefix('dashboard')->middleware('auth:sanctum')->group(function () {
    Route::get('/{anio}', [DashboardController::class, 'dashboard']);
});

// Bitácora
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/bitacoras', [BitacoraController::class, 'index']);
});

// Mapeo 
Route::prefix('config')->middleware('auth:sanctum')->group(function () {
    Route::get('/client', [DashboardController::class, 'getClientConfig']);
});

// Perfil del usuario logueado
Route::prefix('perfil')->middleware('auth:sanctum')->group(function () {
    Route::get('/', [PerfilController::class, 'show']);
    Route::post('/', [PerfilController::class, 'update']);
});

// Ruta para disparar cargos asignados en conceptos de pago
Route::get('/disparar-cargos-test', function () {
    \App\Jobs\GenerarCargosRecurrentes::dispatch();
    return "Job disparado. Revisa la tabla de cargos en un momento.";
});

// Ruta notificacion para residente 
Route::prefix('notificaciones')->middleware('auth:sanctum')->group(function () {
    Route::get('/',                  [NotificacionController::class, 'index']);
    Route::patch('{id}/leer',        [NotificacionController::class, 'marcarLeida']);
    Route::patch('leer-todas',       [NotificacionController::class, 'marcarTodasLeidas']);
});

// Subir imagen del plano del fraccionamiento
Route::post('/fraccionamiento/plano', [FraccionamientoController::class, 'subirPlano'])->middleware('auth:sanctum');

// Alerta de boton de panico
Route::prefix('alertas-panico')->middleware('auth:sanctum')->group(function () {
    Route::get('/',                  [AlertaPanicoController::class, 'index']);
    Route::post('/',                 [AlertaPanicoController::class, 'store']);
    Route::patch('{id}/atender',     [AlertaPanicoController::class, 'atender']);
});

//Ruta temporal
Route::get('/run-migrations-xyz', function () {
    try {
        // Corre las migraciones y los seeders nuevos
        Artisan::call('migrate --seed');
        return 'Migraciones y seeders ejecutados con éxito: <br><pre>' . Artisan::output() . '</pre>';
    } catch (\Exception $e) {
        return 'Error al ejecutar: ' . $e->getMessage();
    }
});

use App\Http\Controllers\AuthController;
use App\Http\Controllers\PermisosController;
use App\Http\Controllers\RolController;
use App\Http\Controllers\ModuloController;
use App\Http\Controllers\FraccionamientoController;
use App\Models\Plan;
use App\Http\Controllers\EstatusLoteController;
use App\Http\Controllers\AccionesController;
use App\Http\Controllers\LoteController;
use App\Http\Controllers\AvisoController;
use App\Http\Controllers\LoteUsuarioController;
use App\Http\Controllers\ReporteController;
use App\Http\Controllers\SeguimientoReporteController;
use App\Http\Controllers\CPController;
use App\Http\Controllers\ResidenteController;
use App\Http\Controllers\PagoController;
use App\Http\Controllers\CargoController;
use App\Http\Controllers\ConceptoPagoController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\BitacoraController;
use App\Http\Controllers\TipoReporteController;
use App\Http\Controllers\PerfilController;
use App\Http\Controllers\NotificacionController;
use App\Http\Controllers\AlertaPanicoController;
use Illuminate\Support\Facades\Artisan;

// ============================================================================
// MIDDLEWARE DE INTERCEPCIÓN GLOBAL PARA CLOUDINARY
// ============================================================================
Route::matched(function () {
    app(\Illuminate\Contracts\Http\Kernel::class)->prependMiddleware(new class {
        public function handle($request, $next) {
            $response = $next($request);
            
            if ($response instanceof \Illuminate\Http\JsonResponse) {
                $data = json_encode($response->getData(), JSON_UNESCAPED_SLASHES);
                
                if (str_contains($data, '/storage/https://res.cloudinary.com')) {
                    $data = str_replace('https://fixly-back-6x75.onrender.com/storage/https://res.cloudinary.com', 'https://res.cloudinary.com', $data);
                    $data = str_replace('https://fixly-back.onrender.com/storage/https://res.cloudinary.com', 'https://res.cloudinary.com', $data);
                    $data = str_replace('/storage/https://res.cloudinary.com', 'https://res.cloudinary.com', $data);
                    $response->setData(json_decode($data));
                }
            }
            return $response;
        }
    });
});
// ============================================================================

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

// Usuarios
Route::apiResource('usuarios', UsuarioController::class)->middleware('auth:sanctum');

// Roles
Route::prefix('roles')->middleware('auth:sanctum')->group(function () {
    Route::get('/', [RolController::class, 'index']);
    Route::post('/', [RolController::class, 'store']);
    Route::get('/{id}', [RolController::class, 'show']);
    Route::put('/{id}', [RolController::class, 'update']);
    Route::delete('/{id}', [RolController::class, 'destroy']);
});

// Permisos
Route::prefix('permisos')->middleware('auth:sanctum')->group(function () {
    Route::get('/', [PermisosController::class, 'index']);
    Route::post('/', [PermisosController::class, 'store']);
    Route::get('/{id}', [PermisosController::class, 'show']);
    Route::put('/{id}', [PermisosController::class, 'update']);
    Route::delete('/{id}', [PermisosController::class, 'destroy']);
});

// Módulos
Route::prefix('modulos')->middleware('auth:sanctum')->group(function () {
    Route::get('/', [ModuloController::class, 'index']);
});

// Código postal
Route::get('/codigo-postal/{cp}', [CPController::class, 'buscar']);

// Registro y login
Route::prefix('auth')->group(function () {
    Route::post('/registro', [AuthController::class, 'registro']);
    Route::post('/login', [AuthController::class, 'login']);

    Route::get('/email/verify/{id}/{hash}', [AuthController::class, 'verifyEmail'])
        ->name('verification.verify');

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::post('/email/resend', [AuthController::class, 'resendVerification']);
        Route::get('/email/check', [AuthController::class, 'checkVerification']);
    });
});

// Fraccionamiento
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/fraccionamiento', [FraccionamientoController::class, 'show']);
    Route::put('/fraccionamiento', [FraccionamientoController::class, 'update']);
});

// Planes
Route::get('/planes', function() {
    return response()->json(Plan::all());
});

// Estatus del lote
Route::middleware('auth:sanctum')->group(function () {
    Route::apiResource('estatus-lote', EstatusLoteController::class);
});

// Acciones
Route::prefix('acciones')->middleware('auth:sanctum')->group(function () {
    Route::get('/', [AccionesController::class, 'index']);
    Route::post('/', [AccionesController::class, 'store']);
    Route::get('/{id}', [AccionesController::class, 'show']);
    Route::put('/{id}', [AccionesController::class, 'update']);
    Route::delete('/{id}', [AccionesController::class, 'destroy']);
});

// Lotes
Route::prefix('lotes')->middleware('auth:sanctum')->group(function () {
    Route::get('/', [LoteController::class, 'index']);
    Route::post('/', [LoteController::class, 'store']);
    Route::get('/{id}', [LoteController::class, 'show']);
    Route::put('/{id}', [LoteController::class, 'update']);
    Route::delete('/{id}', [LoteController::class, 'destroy']);
});

// Lotes-Usuarios
Route::prefix('lotes-usuarios')->middleware('auth:sanctum')->group(function () {
    Route::get('/', [LoteUsuarioController::class, 'index']);
    Route::post('/', [LoteUsuarioController::class, 'store']);
    Route::get('/{id}', [LoteUsuarioController::class, 'show']);
    Route::put('/{id}', [LoteUsuarioController::class, 'update']);
    Route::delete('/{id}', [LoteUsuarioController::class, 'destroy']);
});

// Avisos
Route::prefix('avisos')->middleware('auth:sanctum')->group(function () {
    Route::get('/', [AvisoController::class, 'index']);
    Route::post('/', [AvisoController::class, 'store']);
    Route::get('/{id}', [AvisoController::class, 'show']);
    Route::put('/{id}', [AvisoController::class, 'update']);
    Route::delete('/{id}', [AvisoController::class, 'destroy']);
});

// Reportes
Route::prefix('reportes')->middleware('auth:sanctum')->group(function () {
    Route::get('/', [ReporteController::class, 'index']);
    Route::post('/', [ReporteController::class, 'store']);
    Route::get('/{id}', [ReporteController::class, 'show']);
    Route::get('/lote/{id_lote}', [ReporteController::class, 'reportesPorLote']);
    Route::put('/{id}', [ReporteController::class, 'update']);
    Route::delete('/{id}', [ReporteController::class, 'destroy']);
});

// Seguimiento de reportes
Route::prefix('seguimiento-reporte')->middleware('auth:sanctum')->group(function () {
    Route::get('/', [SeguimientoReporteController::class, 'index']);
    Route::post('/', [SeguimientoReporteController::class, 'store']);
    Route::get('/{id}', [SeguimientoReporteController::class, 'show']);
    Route::put('/{id}', [SeguimientoReporteController::class, 'update']);
    Route::delete('/{id}', [SeguimientoReporteController::class, 'destroy']);
});

// Residentes
Route::prefix('residentes')->middleware('auth:sanctum')->group(function () {
    Route::get('/', [ResidenteController::class, 'index']);
    Route::post('/', [ResidenteController::class, 'store']);
    Route::get('/{id}', [ResidenteController::class, 'show']);
    Route::put('/{id}', [ResidenteController::class, 'update']);
    Route::delete('/{id}', [ResidenteController::class, 'destroy']);
    Route::get('/tipo_residente', [ResidenteController::class, 'tipo_residente']);
});

// Pagos (Conceptos)
Route::prefix('conceptos-pago')->middleware('auth:sanctum')->group(function () {
    Route::get('/', [ConceptoPagoController::class, 'index']);
    Route::post('/', [ConceptoPagoController::class, 'store']);
    Route::get('/{id}', [ConceptoPagoController::class, 'show']);
    Route::put('/{id}', [ConceptoPagoController::class, 'update']);
    Route::delete('/{id}', [ConceptoPagoController::class, 'destroy']);
    Route::get('/{id}/lotes-asignados', [ConceptoPagoController::class, 'getLotesAsignados']);
    Route::post('/{id}/asignar-lotes', [ConceptoPagoController::class, 'asignarLotes']);
});

// Cargos
Route::prefix('cargos')->middleware('auth:sanctum')->group(function () {
    Route::get('/', [CargoController::class, 'index']);
    Route::post('/', [CargoController::class, 'store']);
    Route::get('/{id}', [CargoController::class, 'show']);
    Route::put('/{id}', [CargoController::class, 'update']);
    Route::delete('/{id}', [CargoController::class, 'destroy']);
});

// Pagos (Registros)
Route::prefix('pagos')->middleware('auth:sanctum')->group(function () {
    Route::get('/', [PagoController::class, 'index']);
    Route::post('/', [PagoController::class, 'store']);
    Route::get('/{id}', [PagoController::class, 'show']);
    Route::put('/{id}', [PagoController::class, 'update']);
    Route::delete('/{id}', [PagoController::class, 'destroy']);
});

// Tipo de reporte
Route::prefix('tipo-reporte')->middleware('auth:sanctum')->group(function () {
    Route::get('/', [TipoReporteController::class, 'index']);
    Route::post('/', [TipoReporteController::class, 'store']);
    Route::get('/{id}', [TipoReporteController::class, 'show']);
    Route::put('/{id}', [TipoReporteController::class, 'update']);
    Route::delete('/{id}', [TipoReporteController::class, 'destroy']);
});

// Dashboard
Route::prefix('dashboard')->middleware('auth:sanctum')->group(function () {
    Route::get('/{anio}', [DashboardController::class, 'dashboard']);
});

// Bitácora
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/bitacoras', [BitacoraController::class, 'index']);
});

// Mapeo 
Route::prefix('config')->middleware('auth:sanctum')->group(function () {
    Route::get('/client', [DashboardController::class, 'getClientConfig']);
});

// Perfil del usuario logueado
Route::prefix('perfil')->middleware('auth:sanctum')->group(function () {
    Route::get('/', [PerfilController::class, 'show']);
    Route::post('/', [PerfilController::class, 'update']);
});

// Ruta para disparar cargos asignados en conceptos de pago
Route::get('/disparar-cargos-test', function () {
    \App\Jobs\GenerarCargosRecurrentes::dispatch();
    return "Job disparado. Revisa la tabla de cargos en un momento.";
});

// Ruta notificacion para residente 
Route::prefix('notificaciones')->middleware('auth:sanctum')->group(function () {
    Route::get('/',                  [NotificacionController::class, 'index']);
    Route::patch('{id}/leer',        [NotificacionController::class, 'marcarLeida']);
    Route::patch('leer-todas',       [NotificacionController::class, 'marcarTodasLeidas']);
});

// Subir imagen del plano del fraccionamiento
Route::post('/fraccionamiento/plano', [FraccionamientoController::class, 'subirPlano'])->middleware('auth:sanctum');

// Alerta de boton de panico
Route::prefix('alertas-panico')->middleware('auth:sanctum')->group(function () {
    Route::get('/',                  [AlertaPanicoController::class, 'index']);
    Route::post('/',                 [AlertaPanicoController::class, 'store']);
    Route::patch('{id}/atender',     [AlertaPanicoController::class, 'atender']);
});

//Ruta temporal
Route::get('/run-migrations-xyz', function () {
    try {
        // Corre las migraciones y los seeders nuevos
        Artisan::call('migrate --seed');
        return 'Migraciones y seeders ejecutados con éxito: <br><pre>' . Artisan::output() . '</pre>';
    } catch (\Exception $e) {
        return 'Error al ejecutar: ' . $e->getMessage();
    }
});
