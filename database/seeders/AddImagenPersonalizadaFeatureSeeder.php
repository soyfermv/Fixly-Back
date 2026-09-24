<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Feature;
use App\Models\Plan;
use App\Models\PlanFeature;

class AddImagenPersonalizadaFeatureSeeder extends Seeder
{
    /**
     * Agrega la feature 'imagen_personalizada' sin tocar planes ni features existentes.
     * Seguro de correr una sola vez sobre una BD que ya tiene el PlanFeaturesSeeder original.
     */
    public function run(): void
    {
        $feature = Feature::firstOrCreate(
            ['key' => 'imagen_personalizada'],
            ['type' => 'boolean', 'label' => 'Imagen personalizada del fraccionamiento']
        );

        $valoresPorPlan = [
            'gratis'   => 'false',
            'estandar' => 'false',
            'pro'      => 'true',
        ];

        foreach ($valoresPorPlan as $slug => $valor) {
            $plan = Plan::where('slug', $slug)->first();

            if (!$plan) {
                $this->command->warn("Plan '{$slug}' no encontrado, se omite.");
                continue;
            }

            PlanFeature::updateOrCreate(
                ['id_plan' => $plan->id, 'id_feature' => $feature->id],
                ['value' => $valor]
            );
        }

        $this->command->info('Feature imagen_personalizada agregada correctamente.');
    }
}