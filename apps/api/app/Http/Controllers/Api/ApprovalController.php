<?php

namespace App\Http\Controllers\Api;

use App\Enums\ApprovalStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\ApprovalResource;
use App\Models\Approval;
use App\Services\ApprovalService;
use App\Support\CurrentOrganization;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ApprovalController extends Controller
{
    public function __construct(private readonly ApprovalService $approvals) {}

    public function index(Request $request, CurrentOrganization $current): AnonymousResourceCollection
    {
        $data = $request->validate(['status' => ['nullable', Rule::in(['pending', 'resolved'])]]);

        $query = Approval::query()->where('organization_id', $current->id())
            ->with(['project', 'task.project', 'requesterAgent', 'resolver:id,name'])
            ->latest();

        if (($data['status'] ?? null) === 'pending') {
            $query->where('status', ApprovalStatus::Pending->value)->where('expires_at', '>', now());
        } elseif (($data['status'] ?? null) === 'resolved') {
            $query->where(fn ($q) => $q->where('status', '!=', ApprovalStatus::Pending->value)->orWhere('expires_at', '<=', now()));
        }

        return ApprovalResource::collection($query->limit(200)->get())
            ->additional(['meta' => ['pending' => Approval::query()->where('organization_id', $current->id())
                ->where('status', ApprovalStatus::Pending->value)->where('expires_at', '>', now())->count()]]);
    }

    public function show(CurrentOrganization $current, Approval $approval): ApprovalResource
    {
        abort_unless($approval->organization_id === $current->id(), 404);

        return new ApprovalResource($approval->load(['project', 'task.project', 'requesterAgent', 'resolver:id,name']));
    }

    public function resolve(Request $request, CurrentOrganization $current, Approval $approval): ApprovalResource
    {
        abort_unless($approval->organization_id === $current->id(), 404);
        Gate::authorize('manage', $current->organization);

        $data = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'rejected', 'changes_requested'])],
            'note' => [Rule::requiredIf(fn () => $request->input('decision') !== 'approved'), 'nullable', 'string', 'max:2000'],
        ], ['note.required' => 'Explique o motivo para o agente.']);

        $resolved = $this->approvals->resolve($approval, $request->user(), ApprovalStatus::from($data['decision']), $data['note'] ?? null);

        return new ApprovalResource($resolved->load(['project', 'task.project', 'requesterAgent', 'resolver:id,name']));
    }
}
