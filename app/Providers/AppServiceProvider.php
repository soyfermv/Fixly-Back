<?php

namespace App\Providers;

use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\ServiceProvider;
use App\Services\PlanService;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
            $this->app->singleton(PlanService::class);
    }

    public function boot(): void
    {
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
