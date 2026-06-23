<?php

namespace App\Services;

use App\Models\Fraccionamiento;
use Illuminate\Support\Facades\Cache;

class PlanService
{
    /**
     * Obtiene todas las features del plan de un fraccionamiento.
     * Se cachea por 60 minutos para no repetir queries en cada request.
     */
    private function getFeatures(Fraccionamiento $fraccionamiento): array
    {
        $cacheKey = "plan_features_{$fraccionamiento->id}";

        return Cache::remember($cacheKey, 3600, function () use ($fraccionamiento) {
            return $fraccionamiento->plan
                ->features()
                ->with('feature')
                ->get()
                ->keyBy(fn($pf) => $pf->feature->key)
                ->map(fn($pf) => $pf->value)
                ->toArray();
        });
    }

    /**
     * Verifica si el fraccionamiento tiene una feature boolean habilitada.
     * Uso: $planService->hasFeature($fraccionamiento, 'pagos_stripe')
     */
    public function hasFeature(Fraccionamiento $fraccionamiento, string $key): bool
    {
        $features = $this->getFeatures($fraccionamiento);
        return ($features[$key] ?? 'false') === 'true';
    }

    /**
     * Retorna el límite numérico de una feature.
     * -1 significa ilimitado.
     * Uso: $planService->getLimit($fraccionamiento, 'lotes_max')
     */
    public function getLimit(Fraccionamiento $fraccionamiento, string $key): int
    {
        $features = $this->getFeatures($fraccionamiento);
        return (int) ($features[$key] ?? 0);
    }

    /**
     * Verifica si el valor actual está dentro del límite del plan.
     * Uso: $planService->withinLimit($fraccionamiento, 'lotes_max', $totalLotes)
     */
    public function withinLimit(Fraccionamiento $fraccionamiento, string $key, int $actual): bool
    {
        $limite = $this->getLimit($fraccionamiento, $key);
        return $limite === -1 || $actual < $limite;
    }

    /**
     * Limpia el caché cuando el fraccionamiento cambia de plan.
     */
    public function clearCache(Fraccionamiento $fraccionamiento): void
    {
        Cache::forget("plan_features_{$fraccionamiento->id}");
    }
}