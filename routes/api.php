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
use App\Http\Controllers\CPController;
use App\Http\Controllers\ResidenteController;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

//Usuario esta ruta hace lo mismo de editar,eliminar y actualizar
Route::apiResource('usuarios', UsuarioController::class)->middleware('auth:sanctum');

// Roles
Route::prefix('roles')->middleware('auth:sanctum')->group(function () {
    Route::get('/',        [RolController::class, 'index']);   // listar
    Route::post('/',       [RolController::class, 'store']);   // crear
    Route::get('/{id}',    [RolController::class, 'show']);    // ver uno
    Route::put('/{id}',    [RolController::class, 'update']);  // actualizar
    Route::delete('/{id}', [RolController::class, 'destroy']); // eliminar
});

//Permisos
Route::prefix('permisos')->middleware('auth:sanctum')->group(function () {
    Route::get('/',        [PermisosController::class, 'index']);   // listar
    Route::post('/',       [PermisosController::class, 'store']);   // crear
    Route::get('/{id}',    [PermisosController::class, 'show']);    // ver uno
    Route::put('/{id}',    [PermisosController::class, 'update']);  // actualizar
    Route::delete('/{id}', [PermisosController::class, 'destroy']); // eliminar
});
//modulos
Route::prefix('modulos')->middleware('auth:sanctum')->group(function () {
    Route::get('/',        [ModuloController::class, 'index']);   // listar
});

Route::get('/codigo-postal/{cp}', [CPController::class, 'buscar']);


//Ruta de registro y login
Route::prefix('auth')->group(function () {
    Route::post('/registro', [AuthController::class, 'registro']);
    Route::post('/login',    [AuthController::class, 'login']);

    Route::get('/email/verify/{id}/{hash}', [AuthController::class, 'verifyEmail'])
        ->name('verification.verify');

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/logout',       [AuthController::class, 'logout']);
        Route::post('/email/resend', [AuthController::class, 'resendVerification']);
        Route::get('/email/check',   [AuthController::class, 'checkVerification']);
    });
});


//Ruta de fraccionamiento 
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/fraccionamiento',  [FraccionamientoController::class, 'show']);
    Route::put('/fraccionamiento',  [FraccionamientoController::class, 'update']);
});


//Planes 
Route::get('/planes', function() {
    return response()->json(Plan::all());
});

//Status del lote
Route::middleware('auth:sanctum')->group(function () {
    Route::apiResource('estatus-lote', EstatusLoteController::class);
});

//Acciones
Route::prefix('acciones')->middleware('auth:sanctum')->group(function () {
    Route::get('/',        [AccionesController::class, 'index']);
    Route::post('/',       [AccionesController::class, 'store']);
    Route::get('/{id}',    [AccionesController::class, 'show']);
    Route::put('/{id}',    [AccionesController::class, 'update']);
    Route::delete('/{id}', [AccionesController::class, 'destroy']);
});

//Lote 
Route::prefix('lotes')->middleware('auth:sanctum')->group(function () {
    Route::get('/',        [LoteController::class, 'index']);
    Route::post('/',       [LoteController::class, 'store']);
    Route::get('/{id}',    [LoteController::class, 'show']);
    Route::put('/{id}',    [LoteController::class, 'update']);
    Route::delete('/{id}', [LoteController::class, 'destroy']);
});

// Lotes Usuarios
Route::prefix('lotes-usuarios')->middleware('auth:sanctum')->group(function () {
    Route::get('/',        [LoteUsuarioController::class, 'index']);
    Route::post('/',       [LoteUsuarioController::class, 'store']);
    Route::get('/{id}',    [LoteUsuarioController::class, 'show']);
    Route::put('/{id}',    [LoteUsuarioController::class, 'update']);
    Route::delete('/{id}', [LoteUsuarioController::class, 'destroy']);
});

//Aviso 
Route::prefix('avisos')->middleware('auth:sanctum')->group(function () {
    Route::get('/',        [AvisoController::class, 'index']);
    Route::post('/',       [AvisoController::class, 'store']);
    Route::get('/{id}',    [AvisoController::class, 'show']);
    Route::put('/{id}',    [AvisoController::class, 'update']);
    Route::delete('/{id}', [AvisoController::class, 'destroy']);
});

//residentes
Route::prefix('residentes')->middleware('auth:sanctum')->group(function () {
    Route::get('/',        [ResidenteController::class, 'index']);
    Route::post('/',       [ResidenteController::class, 'store']);
    Route::get('/{id}',    [ResidenteController::class, 'show']);
    Route::put('/{id}',    [ResidenteController::class, 'update']);
    Route::delete('/{id}', [ResidenteController::class, 'destroy']);
    Route::get('/tipo_residente', [ResidenteController::class, 'tipo_residente']);
});
//lotes-usuarios
Route::prefix('lotes-usuarios')->middleware('auth:sanctum')->group(function () {
    Route::get('/',        [LoteUsuarioController::class, 'index']);
    Route::post('/',       [LoteUsuarioController::class, 'store']);
    Route::get('/{id}',    [LoteUsuarioController::class, 'show']);
    Route::put('/{id}',    [LoteUsuarioController::class, 'update']);
    Route::delete('/{id}', [LoteUsuarioController::class, 'destroy']);
});