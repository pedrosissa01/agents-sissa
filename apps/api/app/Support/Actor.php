<?php

namespace App\Support;

use App\Enums\ActorType;
use App\Models\Agent;
use App\Models\User;

/** Quem executa uma ação de domínio (usuário humano, agente via MCP ou sistema). */
final readonly class Actor
{
    public function __construct(public ActorType $type, public ?string $id, public ?string $name = null) {}

    public static function user(User $user): self
    {
        return new self(ActorType::User, $user->getKey(), $user->name);
    }

    public static function agent(Agent $agent): self
    {
        return new self(ActorType::Agent, $agent->getKey(), $agent->name);
    }

    public static function system(): self
    {
        return new self(ActorType::System, null, 'Sistema');
    }
}
