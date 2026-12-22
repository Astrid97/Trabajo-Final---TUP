<?php

namespace App\Providers;

use App\Mail\Transports\BrevoTransport;
use App\Models\Categoria;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use App\Repositories\Contracts\MovimientoRepositoryInterface;
use App\Repositories\Eloquent\MovimientoRepository;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(
            MovimientoRepositoryInterface::class,
            MovimientoRepository::class
        );
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if (app()->environment('production')) {
            URL::forceScheme('https');
        }

        Mail::extend('brevo', function (array $config = []): BrevoTransport {
            return new BrevoTransport(
                apiKey: (string) ($config['key'] ?? config('services.brevo.key', '')),
                endpoint: (string) ($config['endpoint'] ?? config('services.brevo.endpoint', 'https://api.brevo.com/v3/smtp/email')),
                timeout: (int) ($config['timeout'] ?? config('services.brevo.timeout', 10)),
            );
        });

        // Datos minimos para cargar movimientos sin conexion: la cuenta del
        // usuario y el catalogo de categorias (no incluye saldos ni movimientos).
        View::composer('layouts.app', function ($view): void {
            $view->with('offlineContext', [
                'cuentaId' => auth()->user()?->cuenta?->id,
                'categorias' => Categoria::orderBy('nombre')
                    ->get(['id', 'nombre', 'tipo'])
                    ->toArray(),
            ]);
        });
    }
}
