<?php

namespace Database\Seeders;

use App\Models\Organization;
use App\Models\Workflow;
use Illuminate\Database\Seeder;

/**
 * Modelos de workflow da especificação (seção 15). Apenas estrutura — nenhum dado inventado.
 * Idempotente: não sobrescreve workflows editados.
 */
class WorkflowSeeder extends Seeder
{
    public function run(): void
    {
        Organization::query()->each(fn (Organization $org) => $this->seedFor($org));
    }

    public function seedFor(Organization $organization): void
    {
        foreach (self::templates() as $template) {
            Workflow::withTrashed()->firstOrCreate(
                ['organization_id' => $organization->getKey(), 'name' => $template['name'], 'is_system' => true],
                ['description' => $template['description'], 'steps' => $template['steps'], 'max_parallel' => 2],
            );
        }
    }

    /** @return array<int, array{name: string, description: string, steps: array<int, array<string, mixed>>}> */
    public static function templates(): array
    {
        $s = fn (string $key, string $title, ?string $agent, string $instructions, array $deps = [], bool $approval = false, ?string $out = null) => array_filter([
            'key' => $key, 'title' => $title, 'agent' => $agent, 'instructions' => $instructions,
            'depends_on' => $deps, 'requires_approval' => $approval, 'expected_output' => $out, 'max_attempts' => 2,
        ], fn ($v) => $v !== null);

        return [
            [
                'name' => 'Desenvolvimento de funcionalidade',
                'description' => 'Axis especifica, Atlas aprova o plano, Back e Front implementam em paralelo, Sentinel valida e Titan prepara o deploy.',
                'steps' => [
                    $s('spec', 'Especificar a funcionalidade', 'axis', 'Escreva user stories e critérios de aceite verificáveis.', [], false, 'Documento de requisitos no projeto'),
                    $s('aprovar-plano', 'Aprovar especificação', null, 'Revise a especificação antes da implementação.', ['spec'], true),
                    $s('backend', 'Implementar backend', 'back', 'Implemente APIs e regras de negócio com testes.', ['aprovar-plano'], false, 'Código + testes passando'),
                    $s('frontend', 'Implementar frontend', 'front', 'Implemente a interface acessível e responsiva.', ['aprovar-plano'], false, 'Interface integrada à API'),
                    $s('qa', 'Validar qualidade e segurança', 'sentinel', 'Revise o código, rode os testes e valide os critérios de aceite.', ['backend', 'frontend'], false, 'Relatório de QA'),
                    $s('deploy', 'Preparar deploy', 'titan', 'Prepare o deploy; solicite aprovação antes de publicar em produção.', ['qa'], false, 'Plano de deploy + aprovação'),
                ],
            ],
            [
                'name' => 'Campanha de marketing',
                'description' => 'Axis define objetivo e público, Echo cria a campanha, Vektor prepara a abordagem comercial e Atlas consolida.',
                'steps' => [
                    $s('objetivo', 'Definir objetivo e público', 'axis', 'Defina objetivo, público e métricas de sucesso.'),
                    $s('campanha', 'Criar campanha e conteúdos', 'echo', 'Crie plano de conteúdo e textos. Não publique sem aprovação.', ['objetivo'], false, 'Calendário + peças'),
                    $s('comercial', 'Preparar abordagem comercial', 'vektor', 'Roteiros de abordagem e follow-up alinhados à campanha.', ['campanha']),
                    $s('consolidar', 'Consolidar plano', 'atlas', 'Consolide entregas e próximos passos.', ['comercial']),
                ],
            ],
            [
                'name' => 'Auditoria de aplicação',
                'description' => 'Sentinel audita, Back e Front corrigem em paralelo, Titan revisa infraestrutura e Atlas consolida.',
                'steps' => [
                    $s('auditoria', 'Auditar aplicação', 'sentinel', 'Levante vulnerabilidades, bugs e riscos com evidências.', [], false, 'Relatório priorizado'),
                    $s('fix-back', 'Corrigir backend', 'back', 'Corrija os achados de backend com testes de regressão.', ['auditoria']),
                    $s('fix-front', 'Corrigir frontend', 'front', 'Corrija os achados de frontend.', ['auditoria']),
                    $s('infra', 'Revisar infraestrutura', 'titan', 'Revise configuração, backups e monitoramento.', ['fix-back', 'fix-front']),
                    $s('consolidar', 'Consolidar auditoria', 'atlas', 'Resuma o que foi corrigido e o que resta.', ['infra']),
                ],
            ],
            [
                'name' => 'Relatório empresarial',
                'description' => 'Aurum levanta números a partir de dados fornecidos, Axis interpreta e Atlas consolida.',
                'steps' => [
                    $s('numeros', 'Levantar indicadores', 'aurum', 'Analise os dados fornecidos (nunca invente números) e explicite premissas.', [], false, 'Planilha/relatório de indicadores'),
                    $s('analise', 'Interpretar e recomendar', 'axis', 'Interprete os indicadores e recomende prioridades.', ['numeros']),
                    $s('consolidar', 'Consolidar relatório', 'atlas', 'Relatório executivo final.', ['analise']),
                ],
            ],
        ];
    }
}
