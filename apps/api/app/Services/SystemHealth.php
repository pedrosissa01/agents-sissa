<?php

namespace App\Services;

use App\Enums\HealthState;
use App\Enums\IntegrationState;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;
use Laravel\Horizon\Contracts\MasterSupervisorRepository;
use Throwable;

/**
 * Verificações reais de saúde. Nada aqui é simulado: cada item consulta o
 * serviço correspondente no momento da requisição.
 */
class SystemHealth
{
    /** @return array<int, array{key: string, label: string, status: string, detail: string|null, latency_ms: float|null}> */
    public function services(): array
    {
        return [
            $this->check('database', 'PostgreSQL', function () {
                DB::select('select 1');

                return null;
            }),
            $this->check('redis', 'Redis', function () {
                Redis::connection()->ping();

                return null;
            }),
            $this->queue(),
            $this->check('scheduler', 'Agendador', function () {
                $beat = Cache::get('sissa:scheduler:heartbeat');
                if (! $beat) {
                    throw new \RuntimeException('Sem heartbeat do agendador.');
                }
                $age = now()->diffInSeconds(Carbon::parse($beat), true);
                if ($age > 180) {
                    return ['status' => HealthState::Degraded, 'detail' => 'Último heartbeat há '.(int) round($age / 60).' min.'];
                }

                return 'ativo';
            }),
            $this->check('backup', 'Backup do banco', function () {
                $dir = (string) config('sissa.backups_path');
                $files = is_dir($dir) ? (glob($dir.'/*.sql.gz') ?: []) : [];
                if ($files === []) {
                    return ['status' => HealthState::Degraded, 'detail' => 'Nenhum backup encontrado.'];
                }
                $latest = max(array_map('filemtime', $files));
                $hours = (now()->timestamp - $latest) / 3600;

                return $hours > 26
                    ? ['status' => HealthState::Degraded, 'detail' => 'Último backup há '.(int) $hours.' h.']
                    : 'último há '.max(1, (int) round($hours * 60)).' min · '.count($files).' arquivo(s)';
            }),
            $this->check('realtime', 'Reverb (WebSocket)', function () {
                $host = (string) config('broadcasting.connections.reverb.options.host');
                $port = (int) config('broadcasting.connections.reverb.options.port');
                $socket = @fsockopen($host, $port, $errno, $errstr, 1.5);
                if ($socket === false) {
                    throw new \RuntimeException("Sem conexão com {$host}:{$port}");
                }
                fclose($socket);

                return null;
            }),
            $this->check('storage', 'Armazenamento', function () {
                $disk = Storage::disk(config('filesystems.default'));
                $probe = '.health/'.bin2hex(random_bytes(6));
                $disk->put($probe, 'ok');
                $disk->delete($probe);

                return config('filesystems.default');
            }),
        ];
    }

    /** @return array<int, array{key: string, label: string, status: string, detail: string, available_from_phase: int|null}> */
    public function integrations(?string $organizationId = null): array
    {
        $hasApiKey = filled(config('services.anthropic.key'));
        $mcp = $organizationId ? app(McpPresence::class)->integrationStatus($organizationId) : null;
        $local = $organizationId ? app(McpPresence::class)->localAiStatus($organizationId) : null;

        return [
            [
                'key' => 'claude_mcp',
                'label' => 'Claude Code (MCP)',
                'status' => $mcp['status'] ?? IntegrationState::NotConfigured->value,
                'detail' => $mcp['detail'] ?? 'Nenhum token MCP criado.',
                'available_from_phase' => null,
            ],
            [
                'key' => 'local_ai',
                'label' => 'IA local',
                'status' => $local['status'] ?? IntegrationState::NotConfigured->value,
                'detail' => $local['detail'] ?? 'Opcional. Veja como ligar em Servidores MCP.',
                'available_from_phase' => null,
            ],
            [
                'key' => 'anthropic_api',
                'label' => 'API Anthropic (pago)',
                'status' => IntegrationState::NotConfigured->value,
                'detail' => $hasApiKey
                    ? 'Chave presente, mas o provedor ainda não foi implementado.'
                    : 'Desativado — nenhuma chave configurada.',
                'available_from_phase' => 4,
            ],
        ];
    }

    /** @param array<int, array{key: string, status: string}> $services */
    public function overall(array $services): HealthState
    {
        $statuses = array_column($services, 'status', 'key');

        if (($statuses['database'] ?? null) === HealthState::Down->value) {
            return HealthState::Down;
        }

        foreach ($statuses as $status) {
            if ($status !== HealthState::Ok->value) {
                return HealthState::Degraded;
            }
        }

        return HealthState::Ok;
    }

    /** @return array{key: string, label: string, status: string, detail: string|null, latency_ms: float|null} */
    private function queue(): array
    {
        return $this->check('queue', 'Filas (Horizon)', function () {
            $masters = app(MasterSupervisorRepository::class)->all();

            if (count($masters) === 0) {
                throw new \RuntimeException('Horizon não está em execução.');
            }

            $paused = collect($masters)->contains(fn ($m) => ($m->status ?? null) === 'paused');
            if ($paused) {
                return ['status' => HealthState::Degraded, 'detail' => 'Horizon pausado.'];
            }

            $pending = Queue::size();
            $failed = DB::table('failed_jobs')->where('failed_at', '>', now()->subDay())->count();
            $detail = "{$pending} na fila · {$failed} falha(s) em 24h";

            return $failed > 0 || $pending > 500 ? ['status' => HealthState::Degraded, 'detail' => $detail] : $detail;
        });
    }

    /**
     * @param  callable(): (string|null|array{status: HealthState, detail: string})  $probe
     * @return array{key: string, label: string, status: string, detail: string|null, latency_ms: float|null}
     */
    private function check(string $key, string $label, callable $probe): array
    {
        $start = hrtime(true);

        try {
            $result = $probe();
            $latency = round((hrtime(true) - $start) / 1e6, 1);

            if (is_array($result)) {
                return ['key' => $key, 'label' => $label, 'status' => $result['status']->value, 'detail' => $result['detail'], 'latency_ms' => $latency];
            }

            return ['key' => $key, 'label' => $label, 'status' => HealthState::Ok->value, 'detail' => $result, 'latency_ms' => $latency];
        } catch (Throwable $e) {
            Log::warning('health_check_failed', ['check' => $key, 'error' => $e->getMessage()]);

            // Detalhes técnicos (hosts, usuários, SQLSTATE) ficam apenas no log.
            return ['key' => $key, 'label' => $label, 'status' => HealthState::Down->value, 'detail' => 'Falha na verificação — consulte os logs.', 'latency_ms' => null];
        }
    }
}
