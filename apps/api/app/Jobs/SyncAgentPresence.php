<?php

namespace App\Jobs;

use App\Models\Organization;
use App\Services\McpPresence;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SyncAgentPresence implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 55;

    public function handle(McpPresence $presence): void
    {
        $presence->releaseExpiredClaims();
        Organization::query()->pluck('id')->each(fn (string $id) => $presence->sync($id));
    }
}
