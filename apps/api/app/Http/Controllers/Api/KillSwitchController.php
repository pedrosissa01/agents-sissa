<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateKillSwitchRequest;
use App\Services\KillSwitch;
use App\Support\CurrentOrganization;
use Illuminate\Http\JsonResponse;

class KillSwitchController extends Controller
{
    public function __construct(private readonly KillSwitch $killSwitch) {}

    public function show(CurrentOrganization $current): JsonResponse
    {
        return response()->json(['data' => $this->killSwitch->state($current->id())]);
    }

    public function update(UpdateKillSwitchRequest $request, CurrentOrganization $current): JsonResponse
    {
        $this->killSwitch->set(
            $current->id(),
            $request->boolean('active'),
            $request->user(),
            $request->validated('reason'),
        );

        return response()->json(['data' => $this->killSwitch->state($current->id())]);
    }
}
