<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\UsuarioController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\FraccionamientoController;


Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::post('usuarios', [UsuarioController::class, 'store']);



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
