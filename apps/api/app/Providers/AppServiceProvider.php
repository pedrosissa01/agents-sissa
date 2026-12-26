<?php

namespace App\Providers;

use App\Http\Middleware\RecordToolExecution;
use App\Models\PersonalAccessToken;
use App\Support\CurrentOrganization;
use App\Support\McpContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Sanctum\Sanctum;
use LogicException;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Singleton: o mesmo registro do middleware é usado em handle() e terminate().
        $this->app->singleton(RecordToolExecution::class);

        // CurrentOrganization só existe após o middleware ResolveCurrentOrganization.
        // Fora desse contexto, resolver a classe é um erro de programação (falha fechada).
        $this->app->bind(CurrentOrganization::class, function () {
            throw new LogicException('CurrentOrganization não resolvida: rota sem o middleware ResolveCurrentOrganization.');
        });
        $this->app->bind(McpContext::class, function () {
            throw new LogicException('McpContext não resolvido: rota sem o middleware ResolveMcpContext.');
        });
    }

    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());

        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);

        Password::defaults(fn () => Password::min(12)->mixedCase()->numbers());

        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(600)->by($request->user()?->getKey() ?: $request->ip()));

        RateLimiter::for('mcp', function (Request $request) {
            $token = $request->user()?->currentAccessToken();

            return Limit::perMinute(120)->by('mcp|'.($token instanceof PersonalAccessToken ? $token->getKey() : $request->ip()));
        });

        RateLimiter::for('messages', fn (Request $request) => Limit::perMinute(60)->by($request->user()?->getKey() ?: $request->ip()));

        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(20)->by($request->ip()));
    }
}
