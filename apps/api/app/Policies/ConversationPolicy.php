<?php

namespace App\Policies;

use App\Enums\ConversationType;
use App\Models\Conversation;
use App\Models\User;
use App\Support\CurrentOrganization;

class ConversationPolicy
{
    public function view(User $user, Conversation $conversation): bool
    {
        return $conversation->organization_id === app(CurrentOrganization::class)->id()
            && $conversation->hasUser($user);
    }

    public function send(User $user, Conversation $conversation): bool
    {
        return $this->view($user, $conversation);
    }

    /** Somente grupos podem ter título e participantes alterados. */
    public function manage(User $user, Conversation $conversation): bool
    {
        return $conversation->type === ConversationType::Group && $this->view($user, $conversation);
    }
}
