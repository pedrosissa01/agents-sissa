<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Kill switch global por organização. Quando ativo, nenhuma nova execução de
 * agente pode ser iniciada (verificação obrigatória em todo executor/runner a
 * partir da Fase 4) e execuções em andamento devem ser canceladas quando possível.
 */
class KillSwitch
{
    public const KEY = 'kill_switch';

    public function __construct(private readonly ActivityLogger $activity) {}

    /** @return array{active: bool, reason: string|null, changed_at: string|null, changed_by: string|null} */
    public function state(string $organizationId): array
    {
        $value = Setting::query()
            ->where('organization_id', $organizationId)
            ->where('key', self::KEY)
            ->value('value');

        $value = is_string($value) ? json_decode($value, true) : $value;

        return [
            'active' => (bool) ($value['active'] ?? false),
            'reason' => $value['reason'] ?? null,
            'changed_at' => $value['changed_at'] ?? null,
            'changed_by' => $value['changed_by'] ?? null,
        ];
    }

    public function isActive(string $organizationId): bool
    {
        return $this->state($organizationId)['active'];
    }

    /** @return array{active: bool, reason: string|null, changed_at: string, changed_by: string} */
    public function set(string $organizationId, bool $active, User $by, ?string $reason = null): array
    {
        $value = [
            'active' => $active,
            'reason' => $reason,
            'changed_at' => now()->toIso8601String(),
            'changed_by' => $by->name,
        ];

        DB::transaction(function () use ($organizationId, $value, $by, $active, $reason) {
            // upsert atômico: evita violação de unicidade em escritas concorrentes.
            Setting::query()->upsert([[
                'id' => (string) Str::uuid7(),
                'organization_id' => $organizationId,
                'key' => self::KEY,
                'value' => json_encode($value),
                'updated_by' => $by->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]], ['organization_id', 'key'], ['value', 'updated_by', 'updated_at']);

            $this->activity->byUser($by, $active ? 'kill_switch.activated' : 'kill_switch.deactivated', null, array_filter([
                'reason' => $reason,
            ]), $organizationId);
        });

        return $value;
    }
}
