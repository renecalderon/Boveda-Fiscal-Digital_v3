<?php

namespace App\Providers;

use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Gate;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * The policy mappings for the application.
     *
     * @var array<class-string, class-string>
     */
    protected $policies = [
        // Novedades: hoy delega en los permisos, pero deja el lugar para
        // reglas con contexto sin repartir condiciones por los controladores.
        \App\Models\Novedad::class => \App\Policies\NovedadPolicy::class,
        \App\Models\Declaracion::class => \App\Policies\DeclaracionPolicy::class,
        \App\Models\DeclaracionDocumento::class => \App\Policies\DeclaracionDocumentoPolicy::class,
        \App\Models\SolicitudCancelacion::class => \App\Policies\SolicitudCancelacionPolicy::class,
        \App\Models\CancelacionRecibida::class => \App\Policies\CancelacionRecibidaPolicy::class,
        \App\Models\AcuseCancelacion::class => \App\Policies\AcuseCancelacionPolicy::class,
    ];

    /**
     * Register any authentication / authorization services.
     *
     * @return void
     */
    public function boot()
    {
        $this->registerPolicies();

        //
    }
}
