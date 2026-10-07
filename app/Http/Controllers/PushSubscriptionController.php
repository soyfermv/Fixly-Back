<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class PushSubscriptionController extends Controller
{
    public function subscribe(Request $request)
    {
        $this->validate($request, [
            'endpoint' => 'required',
            'keys.auth' => 'required',
            'keys.p256dh' => 'required'
        ]);

        $endpoint = $request->endpoint;
        $key = $request->keys['p256dh'];
        $token = $request->keys['auth'];

        // Guarda o actualiza la suscripción del usuario autenticado
        $request->user()->updatePushSubscription($endpoint, $key, $token);

        return response()->json(['message' => 'Suscripción Push guardada correctamente.'], 200);
    }

    public function unsubscribe(Request $request)
    {
        $this->validate($request, ['endpoint' => 'required']);

        $request->user()->deletePushSubscription($request->endpoint);

        return response()->json(['message' => 'Suscripción eliminada.'], 200);
    }
}