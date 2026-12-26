<?php

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

/*
| Canais privados. A autorização é sempre validada no backend contra a
| associação real do usuário — nunca confie em IDs enviados pelo cliente.
*/

Broadcast::channel('App.Models.User.{id}', function (User $user, string $id) {
    return (string) $user->getKey() === $id;
});

Broadcast::channel('organization.{organizationId}', function (User $user, string $organizationId) {
    return $user->belongsToOrganization($organizationId);
});
