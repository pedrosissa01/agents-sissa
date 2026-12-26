<?php

namespace App\Services;

use App\Enums\ActorType;
use App\Events\ActivityLogged;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Ponto único para registrar auditoria/atividades. Nunca grave segredos em $properties.
 */
class ActivityLogger
{
    public function __construct(private readonly ?Request $request = null) {}

    /**
     * @param  array<string, mixed>  $properties
     */
    public function log(
        string $event,
        ?string $organizationId,
        ActorType $actorType = ActorType::System,
        ?string $actorId = null,
        ?Model $subject = null,
        array $properties = [],
    ): ActivityLog {
        $activity = ActivityLog::create([
            'organization_id' => $organizationId,
            'actor_type' => $actorType,
            'actor_id' => $actorId,
            'event' => $event,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'properties' => $properties,
            'ip_address' => $this->request?->ip(),
            'user_agent' => $this->request ? Str::limit((string) $this->request->userAgent(), 490, '') : null,
        ]);

        ActivityLogged::dispatch($activity);

        return $activity;
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    public function byUser(User $user, string $event, ?Model $subject = null, array $properties = [], ?string $organizationId = null): ActivityLog
    {
        return $this->log(
            $event,
            $organizationId ?? $user->current_organization_id,
            ActorType::User,
            $user->getKey(),
            $subject,
            $properties,
        );
    }
}
