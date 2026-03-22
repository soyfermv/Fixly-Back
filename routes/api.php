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




Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

// Usuarios
Route::prefix('usuarios')->middleware('auth:sanctum')->group(function () {
    Route::get('/',        [UsuarioController::class, 'index']);   // listar
    Route::post('/',       [UsuarioController::class, 'store']);   // crear
    Route::get('/{id}',    [UsuarioController::class, 'show']);    // ver uno
    Route::put('/{id}',    [UsuarioController::class, 'update']);  // actualizar
    Route::delete('/{id}', [UsuarioController::class, 'destroy']); // eliminar
});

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