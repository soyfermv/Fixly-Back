<?php

namespace App\Providers;

use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\ServiceProvider;
use App\Services\PlanService;
use App\Models\Usuario;
use Illuminate\Support\Facades\Gate;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
            $this->app->singleton(PlanService::class);
    }

    public function boot(): void
    {
        $limiteExcedido = fn (Request $request, array $headers) => response()->json(
            ['message' => 'Demasiadas solicitudes'], 429, array_merge($headers, ['Cache-Control' => 'no-store'])
        );
        RateLimiter::for('reparaciones-ip', fn (Request $request) => Limit::perMinute(120)
            ->by('reparaciones-ip:'.$request->ip())->response($limiteExcedido));
        RateLimiter::for('reparaciones-integracion', fn (Request $request) => Limit::perMinute(60)
            ->by('reparaciones-integracion')->response($limiteExcedido));

        // Estos IDs corresponden a los roles usados en el registro y la interfaz.
        Gate::define('administrar', fn (Usuario $usuario) =>
            $usuario->activo && (int) $usuario->id_rol === 1
        );
        Gate::define('consultar-finanzas', fn (Usuario $usuario) =>
            $usuario->activo && in_array((int) $usuario->id_rol, [1, 2], true)
        );
        Gate::define('consultar-reportes', fn (Usuario $usuario) =>
            $usuario->activo && in_array((int) $usuario->id_rol, [1, 2], true)
        );
        Gate::define('enviar-alertas', fn (Usuario $usuario) =>
            $usuario->activo && (int) $usuario->id_rol === 2
        );
        Gate::define('atender-alertas', fn (Usuario $usuario) =>
            $usuario->activo && in_array((int) $usuario->id_rol, [1, 3], true)
        );

        //Aqui esta el contenido que muestra el correo
        VerifyEmail::toMailUsing(function ($notifiable, $url) {
            return (new MailMessage)
                ->greeting('¡Hola!')
                ->subject('Verifica tu correo - Fixly')
                ->line('Haz clic en el botón para verificar tu cuenta.')
                ->action('Verificar correo', $url)
                ->line('Si no creaste una cuenta, ignora este correo.')
                ->salutation('Saludos, Fixly');
        });
        //Esto es al hacer click al boton me renvia a la ruta de correo-verificado
        VerifyEmail::createUrlUsing(function ($notifiable) {
            return "http://localhost:5173/correo-verificado?" . http_build_query([
                'id'   => $notifiable->getKey(),
                'hash' => sha1($notifiable->getEmailForVerification()),
            ]);
        });
    }
}
