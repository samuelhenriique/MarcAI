<?php

namespace App\Providers;

use App\Services\Assistente\Claude;
use App\Services\Assistente\ModeloDeLinguagem;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // O assistente de agendamento usa o Claude; os testes trocam por um modelo simulado
        $this->app->bind(ModeloDeLinguagem::class, fn () => new Claude);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        // URLs dos cadastros em português: /servicos/novo e /servicos/{id}/editar
        Route::resourceVerbs(['create' => 'novo', 'edit' => 'editar']);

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
