<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Pagination\Paginator;
use App\Services\Cancelaciones\CancelacionesPacClient;
use App\Services\Cancelaciones\Contracts\CancelacionCfdiSatClient;
use App\Services\Cancelaciones\FinkokClient;
use App\Services\Sat\SatCancelacionCfdiClient;
use App\Services\Sw\SwClient;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        $this->app->bind(CancelacionesPacClient::class, fn ($app) => config('cancelaciones.pac') === 'finkok'
            ? $app->make(FinkokClient::class)
            : $app->make(SwClient::class));
        $this->app->bind(CancelacionCfdiSatClient::class, SatCancelacionCfdiClient::class);
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        Paginator::useBootstrap();
    }
}
