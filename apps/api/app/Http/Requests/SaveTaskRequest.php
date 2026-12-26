<?php

namespace App\Http\Requests;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Support\CurrentOrganization;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveTaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // membros da organização gerenciam tarefas; escopo garantido pelo controller
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $creating = $this->isMethod('post');
        $org = app(CurrentOrganization::class)->id();

        return [
            'project_id' => [$creating ? 'required' : 'prohibited', 'uuid', Rule::exists('projects', 'id')->where('organization_id', $org)->whereNull('deleted_at')],
            'title' => [$creating ? 'required' : 'sometimes', 'string', 'min:1', 'max:200'],
            'description' => ['nullable', 'string', 'max:50000'],
            'status' => ['sometimes', Rule::enum(TaskStatus::class)],
            'priority' => ['sometimes', Rule::enum(TaskPriority::class)],
            'assignee_agent_id' => ['nullable', 'uuid', Rule::exists('agents', 'id')->where('organization_id', $org)->whereNull('deleted_at')],
            'collaborator_ids' => ['sometimes', 'array', 'max:20'],
            'collaborator_ids.*' => ['uuid', 'distinct', Rule::exists('agents', 'id')->where('organization_id', $org)->whereNull('deleted_at')],
            'parent_id' => ['nullable', 'uuid'],
            'acceptance_criteria' => ['sometimes', 'array', 'max:30'],
            'acceptance_criteria.*.text' => ['required', 'string', 'max:500'],
            'acceptance_criteria.*.done' => ['sometimes', 'boolean'],
            'progress' => ['sometimes', 'integer', 'between:0,100'],
            'result' => ['nullable', 'string', 'max:50000'],
            'due_at' => ['nullable', 'date'],
            'position' => ['sometimes', 'integer', 'between:0,65535'],
            'source_message_id' => [$creating ? 'nullable' : 'prohibited', 'uuid'],
        ];
    }

    /** @return array<string, mixed> */
    public function taskData(): array
    {
        $data = collect($this->validated())->except(['project_id', 'collaborator_ids'])->all();
        if (isset($data['acceptance_criteria'])) {
            $data['acceptance_criteria'] = array_map(fn ($c) => ['text' => $c['text'], 'done' => (bool) ($c['done'] ?? false)], $data['acceptance_criteria']);
        }

        return $data;
    }
}
