<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use App\Services\PlanService;
use App\Models\Fraccionamiento;
use Symfony\Component\HttpFoundation\Response;

class CheckPlanFeature
{
    public function __construct(private PlanService $planService) {}

    public function handle(Request $request, Closure $next, string $feature): Response
    {
        $user = $request->user();

        if (!$user) {
            return response()->json(['message' => 'No autenticado.'], 401);
        }

        $fraccionamiento = Fraccionamiento::find($user->id_fraccionamiento);

        if (!$fraccionamiento) {
            return response()->json(['message' => 'Fraccionamiento no encontrado.'], 404);
        }

        if (!$this->planService->hasFeature($fraccionamiento, $feature)) {
            return response()->json([
                'message' => 'Tu plan actual no incluye esta funcionalidad.',
                'feature' => $feature,
                'upgrade' => true,
            ], 403);
        }

        return $next($request);
    }
}
