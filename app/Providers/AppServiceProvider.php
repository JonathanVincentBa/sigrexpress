<?php

namespace App\Providers;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureAuthSession();
        Gate::define('audit.view', fn (User $user): bool => $user->hasRole('Super Admin'));
        Gate::define('guias.acceso', fn (User $user): bool => $user->isDigitador() || $user->can('guias.ver'));
        Gate::define('clientes.acceso', fn (User $user): bool => $user->isDigitador() || $user->can('clientes.ver'));
        Gate::define('guias.modulos_operativos', fn (User $user): bool => ! $user->isDigitador());
    }

    protected function configureAuthSession(): void
    {
        Event::listen(Login::class, function (Login $event): void {
            if ($event->user && isset($event->user->id_sucursal) && $event->user->id_sucursal !== null) {
                session(['id_sucursal' => $event->user->id_sucursal]);
            }
        });

        Event::listen(Logout::class, function (): void {
            session()->forget('id_sucursal');
        });
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
