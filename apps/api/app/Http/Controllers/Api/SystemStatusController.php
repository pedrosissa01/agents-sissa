<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\KillSwitch;
use App\Services\SystemHealth;
use App\Support\CurrentOrganization;
use Illuminate\Http\JsonResponse;

class SystemStatusController extends Controller
{
    public function __invoke(SystemHealth $health, KillSwitch $killSwitch, CurrentOrganization $current): JsonResponse
    {
        $services = $health->services();

        return response()->json(['data' => [
            'status' => $health->overall($services)->value,
            'checked_at' => now()->toIso8601String(),
            'services' => $services,
            'integrations' => $health->integrations($current->id()),
            'kill_switch' => ['active' => $killSwitch->isActive($current->id())],
        ]]);
    }
}
