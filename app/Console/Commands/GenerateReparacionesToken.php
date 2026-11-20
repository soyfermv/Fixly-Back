<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class GenerateReparacionesToken extends Command
{
    protected $signature = 'integraciones:generar-token-reparaciones';

    protected $description = 'Generar una credencial de reparaciones sin guardarla ni activarla';

    public function handle(): int
    {
        $token = bin2hex(random_bytes(32));
        $this->line('TOKEN_DE_INTEGRACION='.$token);
        $this->line('REPARACIONES_API_TOKEN_HASH='.hash('sha256', $token));
        $this->line('REPARACIONES_API_TOKEN_EXPIRES_AT='.now()->utc()->addDays(90)->format('Y-m-d\TH:i:sP'));
        $this->info('Entrega el token al backend consumidor por un canal privado. Configura solo el hash y el vencimiento en Fixly.');
        $this->info('No se guardó ni activó la credencial.');

        return self::SUCCESS;
    }
}
