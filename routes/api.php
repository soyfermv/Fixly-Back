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
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\PushSubscriptionController;
use Firebase\JWT\JWT;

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
    Route::put('/fraccionamiento', [FraccionamientoController::class, 'update']);
    Route::post('/fraccionamiento/imagen', [FraccionamientoController::class, 'subirImagen']);
    Route::delete('/fraccionamiento/imagen', [FraccionamientoController::class, 'eliminarImagen']);
});

// Planes
Route::get('/planes', function() {
    return response()->json(Plan::where('activo', true)->with('features.feature')->get());
});

// Facturación de Fixly a los administradores, independiente de los pagos de residentes.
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
Route::prefix('residentes')->middleware(['auth:sanctum', 'can:administrar'])->group(function () {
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

// Pagos con tarjeta para residentes. La confirmación llega por webhook de Stripe.
Route::post('/pagos/stripe/intent', [StripePagoController::class, 'createIntent'])
    ->middleware('auth:sanctum');
Route::post('/pagos/stripe/webhook', [StripePagoController::class, 'webhook']);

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

// Web Push Notifications
Route::middleware('auth:sanctum')->group(function () {
    Route::post('/push/subscribe', [PushSubscriptionController::class, 'subscribe']);
    Route::post('/push/unsubscribe', [PushSubscriptionController::class, 'unsubscribe']);
});

// Obtener clave pública VAPID para WebPush (PWA)
Route::get('/vapid-public-key', function () {
    return response()->json([
        'publicKey' => config('webpush.vapid.public_key')
    ]);
});

// Ruta temporal (migraciones y seeders fresh)
Route::get('/run-migrations-xyz', function () {
    try {
        // Reconstruye todas las tablas desde cero y ejecuta los seeders
        Artisan::call('migrate:fresh', [
            '--seed' => true,
            '--force' => true,
        ]);
        $outputMigrate = Artisan::output();

        // Enlace simbólico para almacenamiento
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

// Ruta temporal (migraciones)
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

Route::get('/metabase-token', function () {
    $secretKey = env('METABASE_SECRET_KEY');

    $payload = [
        "resource" => ["dashboard" => 67],
        "params" => (object)[],
        "exp" => time() + (10 * 60) // Expira en 10 minutos
    ];

    $token = JWT::encode($payload, $secretKey, 'HS256');

    return response()->json(['token' => $token]);
});
