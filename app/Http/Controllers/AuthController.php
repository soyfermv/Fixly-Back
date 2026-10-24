<?php

namespace App\Http\Controllers;

use App\Http\Requests\RegisterRequest;
use App\Models\Fraccionamiento;
use App\Models\Plan;
use App\Models\Usuario;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function registro(RegisterRequest $request): JsonResponse
    {
        DB::beginTransaction();

        try {
            // Obtener el ID real del plan gratuito antes de crear registros.
            $planGratis = Plan::where('slug', 'gratis')->first();

            if (!$planGratis) {
                DB::rollBack();

                return response()->json([
                    'message' => 'El plan gratuito no está configurado. Contacta al administrador.',
                ], 503);
            }

            $fraccionamiento = new Fraccionamiento();
            $fraccionamiento->nombre = $request->nombre_fraccionamiento;
            $fraccionamiento->activo = true;
            $fraccionamiento->id_plan = $planGratis->id;
            $fraccionamiento->save();

            $usuario = new Usuario();
            $usuario->nombre = $request->nombre;
            $usuario->apellido_paterno = $request->apellido_paterno;
            $usuario->apellido_materno = $request->apellido_materno;
            $usuario->telefono = $request->telefono;
            $usuario->email = $request->email;
            $usuario->password = bcrypt($request->password);
            $usuario->id_fraccionamiento = $fraccionamiento->id;
            $usuario->id_rol = 1;
            $usuario->activo = true;
            $usuario->terminos_aceptados_at = now();
            $usuario->privacidad_aceptada_at = $usuario->terminos_aceptados_at;
            $usuario->terminos_version = config('legal.terminos_version');
            $usuario->privacidad_version = config('legal.privacidad_version');
            $usuario->save();

            DB::commit();

            //event(new Registered($usuario));

            $token = $usuario->createToken('auth_token')->plainTextToken;
            $fraccionamiento->load('plan.features.feature');
            $fraccionamiento->setRelation('plan', app(\App\Services\PlanService::class)->planVigente($fraccionamiento));

            return response()->json([
            'message'         => 'Registro exitoso',
            'token'           => $token,
            'usuario'         => $usuario,
            'fraccionamiento' => $fraccionamiento,
            'lote' => null,
            'plan'            => [
                'nombre'   => $fraccionamiento->plan->nombre,
                'slug'     => $fraccionamiento->plan->slug,
                'features' => $fraccionamiento->plan
                    ->features
                    ->mapWithKeys(fn($pf) => [
                        $pf->feature->key => $pf->value
                    ]),
            ],
        ], 201);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'message' => 'Error al registrar',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    public function login(Request $request): JsonResponse
    {
        $request->validate([
            'email'    => 'required|email',
            'password' => 'required|string',
        ]);

        $usuario = Usuario::where('email', $request->email)->first();

        if (! $usuario || ! Hash::check($request->password, $usuario->password)) {
            return response()->json(['message' => 'Credenciales incorrectas'], 401);
        }
        if (!$usuario->activo) {
            return response()->json(['message' => 'Esta cuenta está desactivada. Contacta a la administración.'], 403);
        }

        //if ($usuario->id_rol == 1 && ! $usuario->hasVerifiedEmail()) {
        //    return response()->json([
        //        'message' => 'Debes verificar tu correo antes de iniciar sesión'
        //    ], 403);
        //}

        $fraccionamiento = Fraccionamiento::with(['plan.features.feature'])->find($usuario->id_fraccionamiento);
        $fraccionamiento->setRelation('plan', app(\App\Services\PlanService::class)->planVigente($fraccionamiento));

        $lote = DB::table('lotes_usuarios')
            ->where('id_usuario', $usuario->id)
            ->where('activo', 1)
            ->first();

        $token = $usuario->createToken('auth_token')->plainTextToken;

        return response()->json([
            'message'         => 'Login exitoso',
            'token'           => $token,
            'usuario'         => $usuario,
            'fraccionamiento' => $fraccionamiento,
            'lote'            => $lote,
            'plan'            => [
                'nombre'   => $fraccionamiento->plan->nombre,
                'slug'     => $fraccionamiento->plan->slug,
                'features' => $fraccionamiento->plan
                    ->features
                    ->mapWithKeys(fn($pf) => [
                        $pf->feature->key => $pf->value
                    ]),
            ],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Sesión cerrada']);
    }

    public function verifyEmail(Request $request, $id, $hash): JsonResponse
    {
        $usuario = Usuario::findOrFail($id);

        if (! hash_equals((string) $hash, sha1($usuario->getEmailForVerification()))) {
            return response()->json(['message' => 'Enlace inválido'], 403);
        }

        if ($usuario->hasVerifiedEmail()) {
            return response()->json(['message' => 'Ya verificado']);
        }

        $usuario->markEmailAsVerified();

        return response()->json(['message' => 'Correo verificado correctamente']);
    }

    public function resendVerification(Request $request): JsonResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return response()->json(['message' => 'El correo ya está verificado']);
        }

        $request->user()->sendEmailVerificationNotification();

        return response()->json(['message' => 'Correo de verificación reenviado']);
    }

    public function checkVerification(Request $request): JsonResponse
    {
        return response()->json([
            'verificado' => $request->user()->hasVerifiedEmail()
        ]);
    }
}
