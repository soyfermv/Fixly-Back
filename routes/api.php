<?php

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
use App\Http\Controllers\StripePagoController;
use App\Http\Controllers\SuscripcionController;
use App\Http\Controllers\PushSubscriptionController;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Firebase\JWT\JWT;

// ============================================================================
// MI ACTIVIDAD (RESIDENTE)
// ============================================================================
Route::prefix('mi-actividad')->middleware('auth:sanctum')->group(function () {
    Route::get('/', [\App\Http\Controllers\ResidentItemController::class, 'index']);
    Route::delete('/avisos', [\App\Http\Controllers\ResidentItemController::class, 'clearNotices']);
    Route::patch('/{tipo}/{id}', [\App\Http\Controllers\ResidentItemController::class, 'update']);
});

// ============================================================================
// MIDDLEWARE DE INTERCEPCIÓN GLOBAL PARA CLOUDINARY
// ============================================================================
Route::matched(function () {
/** @var \Illuminate\Foundation\Http\Kernel $kernel */
    $kernel = app(\Illuminate\Contracts\Http\Kernel::class);
    $kernel->prependMiddleware(new class {
        public function handle(Request $request, \Closure $next) {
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
Route::apiResource('usuarios', UsuarioController::class)->middleware(['auth:sanctum', 'can:administrar']);

// Roles
Route::prefix('roles')->middleware(['auth:sanctum', 'can:administrar'])->group(function () {
    Route::get('/', [RolController::class, 'index']);
    Route::post('/', [RolController::class, 'store']);
    Route::get('/{id}', [RolController::class, 'show']);
    Route::put('/{id}', [RolController::class, 'update']);
    Route::delete('/{id}', [RolController::class, 'destroy']);
});

// Permisos
Route::prefix('permisos')->middleware(['auth:sanctum', 'can:administrar'])->group(function () {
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
    Route::put('/fraccionamiento', [FraccionamientoController::class, 'update'])->middleware('can:administrar');
    Route::post('/fraccionamiento/imagen', [FraccionamientoController::class, 'subirImagen'])->middleware('can:administrar');
    Route::delete('/fraccionamiento/imagen', [FraccionamientoController::class, 'eliminarImagen'])->middleware('can:administrar');
});

// Planes
Route::get('/planes', function() {
    return response()->json(Plan::where('activo', true)->with('features.feature')->get());
});

// Facturación de Fixly a los administradores
Route::prefix('suscripcion')->middleware(['auth:sanctum', 'can:administrar'])->group(function () {
    Route::get('/', [SuscripcionController::class, 'show']);
    Route::post('/mejora/cotizar', [SuscripcionController::class, 'cotizarMejora'])->middleware('throttle:10,1');
    Route::post('/mejora/confirmar', [SuscripcionController::class, 'confirmarMejora'])->middleware('throttle:10,1');
    Route::post('/reconciliar', [SuscripcionController::class, 'reconciliar'])->middleware('throttle:20,1');
    Route::post('/checkout', [SuscripcionController::class, 'checkout'])->middleware('throttle:10,1');
    Route::post('/portal', [SuscripcionController::class, 'portal'])->middleware('throttle:10,1');
});
Route::post('/suscripcion/webhook', [SuscripcionController::class, 'webhook']);

// Estatus del lote
Route::middleware('auth:sanctum')->group(function () {
    Route::apiResource('estatus-lote', EstatusLoteController::class)
        ->middlewareFor(['store', 'update', 'destroy'], 'can:administrar');
});

// Acciones
Route::prefix('acciones')->middleware('auth:sanctum')->group(function () {
    Route::get('/', [AccionesController::class, 'index']);
    Route::post('/', [AccionesController::class, 'store'])->middleware('can:administrar');
    Route::get('/{id}', [AccionesController::class, 'show']);
    Route::put('/{id}', [AccionesController::class, 'update'])->middleware('can:administrar');
    Route::delete('/{id}', [AccionesController::class, 'destroy'])->middleware('can:administrar');
});

// Lotes
Route::prefix('lotes')->middleware('auth:sanctum')->group(function () {
    Route::get('/', [LoteController::class, 'index']);
    Route::post('/', [LoteController::class, 'store'])->middleware('can:administrar');
    Route::get('/{id}', [LoteController::class, 'show']);
    Route::put('/{id}', [LoteController::class, 'update'])->middleware('can:administrar');
    Route::delete('/{id}', [LoteController::class, 'destroy'])->middleware('can:administrar');
});

// Lotes-Usuarios
Route::prefix('lotes-usuarios')->middleware('auth:sanctum')->group(function () {
    Route::get('/', [LoteUsuarioController::class, 'index']);
    Route::post('/', [LoteUsuarioController::class, 'store'])->middleware('can:administrar');
    Route::get('/{id}', [LoteUsuarioController::class, 'show']);
    Route::put('/{id}', [LoteUsuarioController::class, 'update'])->middleware('can:administrar');
    Route::delete('/{id}', [LoteUsuarioController::class, 'destroy'])->middleware('can:administrar');
});

// Avisos
Route::prefix('avisos')->middleware('auth:sanctum')->group(function () {
    Route::get('/', [AvisoController::class, 'index']);
    Route::post('/', [AvisoController::class, 'store'])->middleware('can:administrar');
    Route::get('/{id}', [AvisoController::class, 'show']);
    Route::put('/{id}', [AvisoController::class, 'update'])->middleware('can:administrar');
    Route::delete('/{id}', [AvisoController::class, 'destroy'])->middleware('can:administrar');
});

// Reportes
Route::prefix('reportes')->middleware(['auth:sanctum', 'can:consultar-reportes'])->group(function () {
    Route::get('/mis-domicilios', [ReporteController::class, 'misDomicilios']);
    Route::delete('/{id}/mi-lista', [ReporteController::class, 'ocultar']);
    Route::get('/', [ReporteController::class, 'index']);
    Route::post('/', [ReporteController::class, 'store']);
    Route::get('/{id}', [ReporteController::class, 'show']);
    Route::get('/lote/{id_lote}', [ReporteController::class, 'reportesPorLote']);
    Route::put('/{id}', [ReporteController::class, 'update'])->middleware('can:administrar');
    Route::delete('/{id}', [ReporteController::class, 'destroy'])->middleware('can:administrar');
});

// Seguimiento de reportes
Route::prefix('seguimiento-reporte')->middleware(['auth:sanctum', 'can:consultar-reportes'])->group(function () {
    Route::get('/', [SeguimientoReporteController::class, 'index']);
    Route::post('/', [SeguimientoReporteController::class, 'store'])->middleware('can:administrar');
    Route::get('/{id}', [SeguimientoReporteController::class, 'show']);
    Route::put('/{id}', [SeguimientoReporteController::class, 'update'])->middleware('can:administrar');
    Route::delete('/{id}', [SeguimientoReporteController::class, 'destroy'])->middleware('can:administrar');
});

// Residentes
Route::prefix('residentes')->middleware(['auth:sanctum', 'can:administrar'])->group(function () {
    Route::get('/', [ResidenteController::class, 'index']);
    Route::post('/', [ResidenteController::class, 'store']);
    Route::get('/{id}', [ResidenteController::class, 'show']);
    Route::put('/{id}', [ResidenteController::class, 'update']);
    Route::delete('/{id}', [ResidenteController::class, 'destroy']);
    Route::get('/tipo_residente', [ResidenteController::class, 'tipo_residente']);
});

// Pagos (Conceptos)
Route::prefix('conceptos-pago')->middleware(['auth:sanctum', 'can:administrar'])->group(function () {
    Route::get('/listado', [ConceptoPagoController::class, 'listado'])->middleware('can:administrar');
    Route::get('/', [ConceptoPagoController::class, 'index']);
    Route::post('/', [ConceptoPagoController::class, 'store'])->middleware('can:administrar');
    Route::get('/{id}', [ConceptoPagoController::class, 'show']);
    Route::put('/{id}', [ConceptoPagoController::class, 'update'])->middleware('can:administrar');
    Route::delete('/{id}', [ConceptoPagoController::class, 'destroy'])->middleware('can:administrar');
    Route::get('/{id}/lotes-asignados', [ConceptoPagoController::class, 'getLotesAsignados']);
    Route::post('/{id}/asignar-lotes', [ConceptoPagoController::class, 'asignarLotes'])->middleware('can:administrar');
});

// Cargos
Route::prefix('cargos')->middleware(['auth:sanctum', 'can:consultar-finanzas'])->group(function () {
    Route::get('/', [CargoController::class, 'index']);
    Route::post('/', [CargoController::class, 'store'])->middleware('can:administrar');
    Route::get('/{id}', [CargoController::class, 'show']);
    Route::put('/{id}', [CargoController::class, 'update'])->middleware('can:administrar');
    Route::delete('/{id}', [CargoController::class, 'destroy'])->middleware('can:administrar');
});

// Pagos (Registros)
Route::prefix('pagos')->middleware(['auth:sanctum', 'can:consultar-finanzas'])->group(function () {
    Route::get('/', [PagoController::class, 'index']);
    Route::post('/', [PagoController::class, 'store'])->middleware('can:administrar');
    Route::get('/{id}', [PagoController::class, 'show']);
    Route::put('/{id}', [PagoController::class, 'update'])->middleware('can:administrar');
    Route::delete('/{id}', [PagoController::class, 'destroy'])->middleware('can:administrar');
});

// Pagos con tarjeta para residentes
Route::post('/pagos/stripe/intent', [StripePagoController::class, 'createIntent'])
    ->middleware('auth:sanctum');
Route::post('/pagos/stripe/webhook', [StripePagoController::class, 'webhook']);

// Tipo de reporte
Route::prefix('tipo-reporte')->middleware('auth:sanctum')->group(function () {
    Route::get('/', [TipoReporteController::class, 'index']);
    Route::post('/', [TipoReporteController::class, 'store'])->middleware('can:administrar');
    Route::get('/{id}', [TipoReporteController::class, 'show']);
    Route::put('/{id}', [TipoReporteController::class, 'update'])->middleware('can:administrar');
    Route::delete('/{id}', [TipoReporteController::class, 'destroy'])->middleware('can:administrar');
});

// Dashboard
Route::prefix('dashboard')->middleware(['auth:sanctum', 'can:administrar'])->group(function () {
    Route::get('/{anio}', [DashboardController::class, 'dashboard']);
});

// Bitácora
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/bitacoras', [BitacoraController::class, 'index'])->middleware('can:administrar');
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

// Notificaciones
Route::prefix('notificaciones')->middleware('auth:sanctum')->group(function () {
    Route::delete('/', [NotificacionController::class, 'limpiarHistorial']);
    Route::get('/',                  [NotificacionController::class, 'index']);
    Route::patch('{id}/leer',        [NotificacionController::class, 'marcarLeida']);
    Route::patch('leer-todas',       [NotificacionController::class, 'marcarTodasLeidas']);
});

// Subir imagen del plano
Route::post('/fraccionamiento/plano', [FraccionamientoController::class, 'subirPlano'])->middleware(['auth:sanctum', 'can:administrar']);

// Alerta botón de pánico
Route::prefix('alertas-panico')->middleware('auth:sanctum')->group(function () {
    Route::get('/',                  [AlertaPanicoController::class, 'index'])->middleware('can:atender-alertas');
    Route::post('/',                 [AlertaPanicoController::class, 'store'])->middleware('can:enviar-alertas');
    Route::patch('{id}/atender',     [AlertaPanicoController::class, 'atender'])->middleware('can:atender-alertas');
});

// Web Push Notifications
Route::middleware('auth:sanctum')->group(function () {
    Route::post('/push/subscribe', [PushSubscriptionController::class, 'subscribe']);
    Route::post('/push/unsubscribe', [PushSubscriptionController::class, 'unsubscribe']);
});

// Obtener clave pública VAPID
Route::get('/vapid-public-key', function () {
    return response()->json([
        'publicKey' => config('webpush.vapid.public_key')
    ]);
});

// Stripe Connect
Route::prefix('stripe-connect')->middleware(['auth:sanctum', 'can:administrar'])->group(function () {
    Route::get('/', [\App\Http\Controllers\StripeConnectController::class, 'show']);
    Route::post('/onboarding', [\App\Http\Controllers\StripeConnectController::class, 'onboarding'])->middleware('throttle:10,1');
    Route::post('/reconciliar', [\App\Http\Controllers\StripeConnectController::class, 'reconciliar'])->middleware('throttle:20,1');
});
Route::post('/stripe-connect/webhook', [\App\Http\Controllers\StripeConnectController::class, 'webhook']);

// ============================================================================
// RUTAS LOCALES / DESARROLLO Y METABASE
// ============================================================================
Route::get('/disparar-cargos-test', function () {
    \App\Jobs\GenerarCargosRecurrentes::dispatch();
    return "Job disparado. Revisa la tabla de cargos en un momento.";
});

Route::get('/metabase-token', function () {
    $secretKey = env('METABASE_SECRET_KEY');

    $payload = [
        "resource" => ["dashboard" => 67],
        "params" => (object)[],
        "exp" => time() + (10 * 60)
    ];

    $token = JWT::encode($payload, $secretKey, 'HS256');

    return response()->json(['token' => $token]);
});

Route::get('/run-migrations-xyz', function () {
    try {
        Artisan::call('migrate:fresh', [
            '--seed' => true,
            '--force' => true,
        ]);
        $outputMigrate = Artisan::output();

        Artisan::call('storage:link');
        $outputStorage = Artisan::output();

        return response()->json([
            'status' => 'éxito',
            'mensaje' => 'Base de datos migrada y sembrada correctamente',
            'detalles' => [
                'migrate_fresh_with_seed' => $outputMigrate,
                'storage_link' => $outputStorage,
            ]
        ]);
    } catch (\Exception $e) {
        return response()->json([
            'status' => 'error',
            'mensaje' => $e->getMessage(),
            'trace' => $e->getTraceAsString()
        ], 500);
    }
});

Route::get('/run-only-migrations-xyz', function () {
    try {
        Artisan::call('migrate', [
            '--force' => true,
        ]);
        $outputMigrate = Artisan::output();

        return response()->json([
            'status' => 'éxito',
            'mensaje' => 'Migraciones ejecutadas correctamente',
            'detalles' => [
                'migrate' => $outputMigrate,
            ]
        ]);
    } catch (\Exception $e) {
        return response()->json([
            'status' => 'error',
            'mensaje' => $e->getMessage(),
            'trace' => $e->getTraceAsString()
        ], 500);
    }
});
