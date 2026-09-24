<?php

namespace Tests\Unit;

use App\Models\Cargo;
use App\Models\ConceptoPago;
use Tests\TestCase;

class CargoTest extends TestCase
{
    public function test_calculates_due_date_from_issue_date_concept_day_and_grace_days(): void
    {
        $concepto = new ConceptoPago([
            'dia_cobro' => 10,
            'dias_gracia' => 5,
        ]);

        $fecha = Cargo::calcularFechaVencimiento('2026-09-01', $concepto);

        $this->assertSame('2026-09-15', $fecha->toDateString());
    }

    public function test_uses_next_month_when_collection_day_has_passed(): void
    {
        $concepto = new ConceptoPago([
            'dia_cobro' => 10,
            'dias_gracia' => 5,
        ]);

        $fecha = Cargo::calcularFechaVencimiento('2026-09-20', $concepto);

        $this->assertSame('2026-10-15', $fecha->toDateString());
    }

    public function test_clamps_collection_day_to_the_last_day_of_february(): void
    {
        $concepto = new ConceptoPago([
            'dia_cobro' => 31,
            'dias_gracia' => 0,
        ]);

        $fecha = Cargo::calcularFechaVencimiento('2026-02-01', $concepto);

        $this->assertSame('2026-02-28', $fecha->toDateString());
    }

    public function test_keeps_february_29_in_a_leap_year(): void
    {
        $concepto = new ConceptoPago([
            'dia_cobro' => 31,
            'dias_gracia' => 0,
        ]);

        $fecha = Cargo::calcularFechaVencimiento('2028-02-01', $concepto);

        $this->assertSame('2028-02-29', $fecha->toDateString());
    }

    public function test_synchronizes_unpaid_status_from_due_date(): void
    {
        $cargo = new Cargo([
            'fecha_vencimiento' => now()->subDay()->toDateString(),
            'estatus' => 'pendiente',
        ]);

        $cargo->sincronizarEstatusPorVencimiento();

        $this->assertSame('vencido', $cargo->estatus);
    }
}
