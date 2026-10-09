<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class PushSubscriptionController extends Controller
{
    public function subscribe(Request $request)
    {
        $request->validate([
            'endpoint' => 'required|string|url:https|max:2048',
            'keys.auth' => 'required|string|max:255',
            'keys.p256dh' => 'required|string|max:255',
            'contentEncoding' => 'nullable|in:aesgcm,aes128gcm'
        ]);

        $user = $request->user();

        if (!$user) {
            return response()->json(['message' => 'Usuario no autenticado.'], 401);
        }

        $endpoint = $request->endpoint;
        $key = $request->input('keys.p256dh');
        $token = $request->input('keys.auth');
        $encoding = $request->input('contentEncoding') ?? 'aes128gcm';

        // Guarda o actualiza la suscripción del usuario autenticado
        $user->updatePushSubscription($endpoint, $key, $token, $encoding);

        return response()->json(['message' => 'Suscripción Push guardada correctamente.'], 200);
    }

    public function unsubscribe(Request $request)
    {
        $request->validate([
            'endpoint' => 'required'
        ]);

        $user = $request->user();

        if ($user) {
            $user->deletePushSubscription($request->endpoint);
        }

        return response()->json(['message' => 'Suscripción eliminada.'], 200);
    }
}