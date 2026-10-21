<?php

namespace Database\Seeders;

use App\Models\Feature;
use App\Models\Plan;
use App\Models\PlanFeature;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PlanFeaturesSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    // database/seeders/PlanFeaturesSeeder.php
    public function run(): void
    {
        DB::transaction(function () {
            $ahora = now();

            // Catálogo de planes: conservar los registros existentes por slug.
            $planes = [
                [
                    'nombre' => 'Plan Gratis',
                    'slug' => 'gratis',
                    'descripcion' => 'Acceso básico para fraccionamientos pequeños.',
                    'precio' => 0,
                    'max_lotes' => 20,
                    'max_usuarios' => 20,
                ],
                [
                    'nombre' => 'Plan Estándar',
                    'slug' => 'estandar',
                    'descripcion' => 'Funcionalidades operativas con soporte prioritario.',
                    'precio' => 2499.00,
                    'max_lotes' => 80,
                    'max_usuarios' => 80,
                ],
                [
                    'nombre' => 'Plan Pro',
                    'slug' => 'pro',
                    'descripcion' => 'Acceso completo con Stripe, pánico y atención continua.',
                    'precio' => 3599.00,
                    'max_lotes' => null,
                    'max_usuarios' => null,
                ],
            ];

            foreach ($planes as $plan) {
                $existe = DB::table('planes')
                    ->where('slug', $plan['slug'])
                    ->exists();

                if (!$existe) {
                    DB::table('planes')->insert(array_merge($plan, [
                        'created_at' => $ahora,
                        'updated_at' => $ahora,
                    ]));
                }
            }

            // Crear únicamente las funcionalidades faltantes.
            $features = [
                ['key' => 'lotes_max', 'type' => 'limit', 'label' => 'Límite de lotes'],
                ['key' => 'residentes_max', 'type' => 'limit', 'label' => 'Límite de residentes'],
                ['key' => 'avisos_mes_max', 'type' => 'limit', 'label' => 'Avisos por mes'],
                ['key' => 'reportes_mes_max', 'type' => 'limit', 'label' => 'Reportes por mes'],
                ['key' => 'dashboard_metricas', 'type' => 'boolean', 'label' => 'Dashboard con métricas'],
                ['key' => 'dashboard_avanzado', 'type' => 'boolean', 'label' => 'Dashboard avanzado'],
                ['key' => 'app_movil', 'type' => 'boolean', 'label' => 'App móvil básica'],
                ['key' => 'app_movil_completa', 'type' => 'boolean', 'label' => 'App móvil completa'],
                ['key' => 'pagos_stripe', 'type' => 'boolean', 'label' => 'Pagos automáticos Stripe'],
                ['key' => 'boton_panico', 'type' => 'boolean', 'label' => 'Botón de pánico 24/7'],
                ['key' => 'soporte_prioritario', 'type' => 'boolean', 'label' => 'Soporte prioritario'],
                ['key' => 'soporte_continuo', 'type' => 'boolean', 'label' => 'Atención continua'],
                ['key' => 'mapa_lotes', 'type' => 'boolean', 'label' => 'Mapa de lotes'],
                [
                    'key' => 'imagen_personalizada',
                    'type' => 'boolean',
                    'label' => 'Imagen personalizada del fraccionamiento',
                ],
            ];

            foreach ($features as $feature) {
                Feature::firstOrCreate(
                    ['key' => $feature['key']],
                    [
                        'type' => $feature['type'],
                        'label' => $feature['label'],
                    ]
                );
            }

            $valores = [
                'gratis' => [
                    'lotes_max' => '20',
                    'residentes_max' => '20',
                    'avisos_mes_max' => '2',
                    'reportes_mes_max' => '3',
                    'dashboard_metricas' => 'false',
                    'dashboard_avanzado' => 'false',
                    'app_movil' => 'false',
                    'app_movil_completa' => 'false',
                    'pagos_stripe' => 'false',
                    'boton_panico' => 'false',
                    'soporte_prioritario' => 'false',
                    'soporte_continuo' => 'false',
                    'mapa_lotes' => 'false',
                    'imagen_personalizada' => 'false',
                ],
                'estandar' => [
                    'lotes_max' => '80',
                    'residentes_max' => '80',
                    'avisos_mes_max' => '-1',
                    'reportes_mes_max' => '-1',
                    'dashboard_metricas' => 'true',
                    'dashboard_avanzado' => 'false',
                    'app_movil' => 'true',
                    'app_movil_completa' => 'false',
                    'pagos_stripe' => 'false',
                    'boton_panico' => 'false',
                    'soporte_prioritario' => 'true',
                    'soporte_continuo' => 'false',
                    'mapa_lotes' => 'false',
                    'imagen_personalizada' => 'false',
                ],
                'pro' => [
                    'lotes_max' => '-1',
                    'residentes_max' => '-1',
                    'avisos_mes_max' => '-1',
                    'reportes_mes_max' => '-1',
                    'dashboard_metricas' => 'true',
                    'dashboard_avanzado' => 'true',
                    'app_movil' => 'true',
                    'app_movil_completa' => 'true',
                    'pagos_stripe' => 'true',
                    'boton_panico' => 'true',
                    'soporte_prioritario' => 'true',
                    'soporte_continuo' => 'true',
                    'mapa_lotes' => 'true',
                    'imagen_personalizada' => 'true',
                ],
            ];

            // Usar los IDs reales y conservar las relaciones ya configuradas.
            foreach ($valores as $slug => $featuresDelPlan) {
                $plan = Plan::where('slug', $slug)->firstOrFail();

                foreach ($featuresDelPlan as $key => $value) {
                    $feature = Feature::where('key', $key)->firstOrFail();

                    PlanFeature::firstOrCreate(
                        [
                            'id_plan' => $plan->id,
                            'id_feature' => $feature->id,
                        ],
                        ['value' => $value]
                    );
                }
            }
        });
    }
}