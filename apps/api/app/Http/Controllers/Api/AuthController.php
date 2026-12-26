<?php

namespace App\Http\Controllers\Api;

use App\Enums\ActorType;
use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    private const MAX_ATTEMPTS = 5;

    /** Limite por e-mail independente de IP (defesa contra rotação de IPs). */
    private const MAX_ATTEMPTS_PER_EMAIL = 10;

    public function __construct(private readonly ActivityLogger $activity) {}

    public function login(LoginRequest $request): UserResource
    {
        $key = $request->throttleKey();

        $emailKey = 'login-email|'.$request->string('email')->lower();

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS) || RateLimiter::tooManyAttempts($emailKey, self::MAX_ATTEMPTS_PER_EMAIL)) {
            $seconds = max(RateLimiter::availableIn($key), RateLimiter::availableIn($emailKey));
            throw ValidationException::withMessages([
                'email' => "Muitas tentativas. Tente novamente em {$seconds} segundos.",
            ])->status(429);
        }

        // Consulta sempre executada (sucesso ou falha) para não criar diferença de tempo.
        $known = User::query()->where('email', $request->input('email'))->first();

        if (! Auth::guard('web')->attempt($request->only('email', 'password'), $request->boolean('remember'))) {
            RateLimiter::hit($key, 60);
            RateLimiter::hit($emailKey, 15 * 60);

            $this->activity->log(
                'auth.login_failed',
                $known?->current_organization_id,
                ActorType::System,
                properties: ['email_hash' => hash('sha256', strtolower((string) $request->input('email')))],
            );

            throw ValidationException::withMessages(['email' => 'Credenciais inválidas.']);
        }

        RateLimiter::clear($key);
        RateLimiter::clear($emailKey);
        $request->session()->regenerate();

        /** @var User $user */
        $user = Auth::guard('web')->user();
        $this->activity->byUser($user, 'auth.login');

        return new UserResource($user->load('currentOrganization'));
    }

    public function me(Request $request): UserResource
    {
        return new UserResource($request->user()->load('currentOrganization'));
    }

    public function logout(Request $request): Response
    {
        abort_unless($request->hasSession(), 403, 'Logout disponível apenas para a sessão do navegador.');

        $user = $request->user();
        if ($user) {
            $this->activity->byUser($user, 'auth.logout');
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }
}
