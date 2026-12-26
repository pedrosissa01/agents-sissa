<?php

use App\Http\Controllers\Api\ActivityController;
use App\Http\Controllers\Api\AgentController;
use App\Http\Controllers\Api\ApprovalController;
use App\Http\Controllers\Api\ArtifactController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CommandController;
use App\Http\Controllers\Api\ConversationController;
use App\Http\Controllers\Api\KillSwitchController;
use App\Http\Controllers\Api\KnowledgeController;
use App\Http\Controllers\Api\McpController;
use App\Http\Controllers\Api\McpKnowledgeController;
use App\Http\Controllers\Api\McpOrchestrationController;
use App\Http\Controllers\Api\McpTokenController;
use App\Http\Controllers\Api\McpWorkController;
use App\Http\Controllers\Api\MemoryController;
use App\Http\Controllers\Api\MessageController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\ProjectController;
use App\Http\Controllers\Api\SystemStatusController;
use App\Http\Controllers\Api\TaskController;
use App\Http\Controllers\Api\UsageController;
use App\Http\Controllers\Api\WorkflowController;
use App\Http\Middleware\RecordToolExecution;
use App\Http\Middleware\ResolveCurrentOrganization;
use App\Http\Middleware\ResolveMcpContext;
use Illuminate\Support\Facades\Route;

/*
| Todas as rotas abaixo recebem o prefixo /api.
| Autenticação: sessão (Sanctum SPA, mesma origem) ou token Sanctum com escopos.
*/

Route::prefix('auth')->group(function () {
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:login');
    Route::post('logout', [AuthController::class, 'logout'])->middleware('auth:sanctum');
    Route::get('me', [AuthController::class, 'me'])->middleware(['auth:sanctum', ResolveCurrentOrganization::class]);
});

Route::middleware(['auth:sanctum', ResolveCurrentOrganization::class])->group(function () {
    Route::get('system/status', SystemStatusController::class);

    Route::get('activity', [ActivityController::class, 'index']);
    Route::get('activity/export', [ActivityController::class, 'export']);
    Route::get('usage', UsageController::class);

    Route::get('kill-switch', [KillSwitchController::class, 'show']);
    Route::put('kill-switch', [KillSwitchController::class, 'update']);

    Route::get('notifications', [NotificationController::class, 'index']);
    Route::post('notifications/read-all', [NotificationController::class, 'markAllAsRead']);
    Route::post('notifications/{notification}/read', [NotificationController::class, 'markAsRead'])->whereUuid('notification');

    Route::get('agents', [AgentController::class, 'index']);
    Route::post('agents', [AgentController::class, 'store']);
    Route::get('agents/{agent}', [AgentController::class, 'show']);
    Route::patch('agents/{agent}', [AgentController::class, 'update']);
    Route::delete('agents/{agent}', [AgentController::class, 'destroy']);
    Route::get('agents/{agent}/versions', [AgentController::class, 'versions']);
    Route::post('agents/{agent}/versions', [AgentController::class, 'publishVersion']);
    Route::post('agents/{agent}/versions/{version}/restore', [AgentController::class, 'restoreVersion'])->whereUuid('version');

    Route::get('mcp-tokens', [McpTokenController::class, 'index']);
    Route::post('mcp-tokens', [McpTokenController::class, 'store']);
    Route::delete('mcp-tokens/{token}', [McpTokenController::class, 'destroy'])->whereNumber('token');

    Route::get('tasks', [TaskController::class, 'index']);
    Route::post('tasks', [TaskController::class, 'store']);
    Route::get('tasks/{task}', [TaskController::class, 'show']);
    Route::patch('tasks/{task}', [TaskController::class, 'update']);
    Route::delete('tasks/{task}', [TaskController::class, 'destroy']);
    Route::post('tasks/{task}/comments', [TaskController::class, 'comment']);
    Route::post('tasks/{task}/dependencies', [TaskController::class, 'addDependency']);
    Route::delete('tasks/{task}/dependencies/{dependency}', [TaskController::class, 'removeDependency']);

    Route::post('tasks/{task}/artifacts', [ArtifactController::class, 'uploadToTask'])->whereUuid('task')->middleware('throttle:messages');
    Route::get('artifacts', [ArtifactController::class, 'index']);
    Route::get('artifacts/{artifact}/download', [ArtifactController::class, 'download'])->whereUuid('artifact');
    Route::post('conversations/{conversation}/attachments', [ArtifactController::class, 'uploadToConversation'])->whereUuid('conversation')->middleware('throttle:messages');

    Route::get('commands', [CommandController::class, 'index']);
    Route::post('commands', [CommandController::class, 'store']);
    Route::get('commands/{command}', [CommandController::class, 'show'])->whereUuid('command');
    Route::post('commands/{command}/cancel', [CommandController::class, 'cancel'])->whereUuid('command');
    Route::post('commands/{command}/notes', [CommandController::class, 'note'])->whereUuid('command');

    Route::get('workflows', [WorkflowController::class, 'index']);
    Route::post('workflows', [WorkflowController::class, 'store']);
    Route::get('workflows/{workflow}', [WorkflowController::class, 'show'])->whereUuid('workflow');
    Route::put('workflows/{workflow}', [WorkflowController::class, 'update'])->whereUuid('workflow');
    Route::delete('workflows/{workflow}', [WorkflowController::class, 'destroy'])->whereUuid('workflow');
    Route::post('workflows/{workflow}/run', [WorkflowController::class, 'run'])->whereUuid('workflow');

    Route::get('memories', [MemoryController::class, 'index']);
    Route::post('memories', [MemoryController::class, 'store']);
    Route::patch('memories/{memory}', [MemoryController::class, 'update'])->whereUuid('memory');
    Route::delete('memories/{memory}', [MemoryController::class, 'destroy'])->whereUuid('memory');

    Route::get('knowledge', [KnowledgeController::class, 'index']);
    Route::get('knowledge/folders', [KnowledgeController::class, 'folders']);
    Route::post('knowledge', [KnowledgeController::class, 'store']);
    Route::post('knowledge/import', [KnowledgeController::class, 'import'])->middleware('throttle:messages');
    Route::get('knowledge/{document}', [KnowledgeController::class, 'show'])->whereUuid('document');
    Route::patch('knowledge/{document}', [KnowledgeController::class, 'update'])->whereUuid('document');
    Route::delete('knowledge/{document}', [KnowledgeController::class, 'destroy'])->whereUuid('document');
    Route::get('knowledge/{document}/versions', [KnowledgeController::class, 'versions'])->whereUuid('document');
    Route::post('knowledge/{document}/versions/{version}/restore', [KnowledgeController::class, 'restore'])->whereUuid('document')->whereNumber('version');

    Route::get('approvals', [ApprovalController::class, 'index']);
    Route::get('approvals/{approval}', [ApprovalController::class, 'show'])->whereUuid('approval');
    Route::post('approvals/{approval}/resolve', [ApprovalController::class, 'resolve'])->whereUuid('approval');

    Route::get('projects', [ProjectController::class, 'index']);
    Route::post('projects', [ProjectController::class, 'store']);
    Route::get('projects/{project}', [ProjectController::class, 'show']);
    Route::patch('projects/{project}', [ProjectController::class, 'update']);
    Route::delete('projects/{project}', [ProjectController::class, 'destroy']);

    Route::get('conversations', [ConversationController::class, 'index']);
    Route::post('conversations/groups', [ConversationController::class, 'storeGroup']);
    Route::post('conversations/direct/{agent}', [ConversationController::class, 'direct'])->whereUuid('agent');
    Route::get('conversations/{conversation}', [ConversationController::class, 'show'])->whereUuid('conversation');
    Route::patch('conversations/{conversation}', [ConversationController::class, 'update'])->whereUuid('conversation');
    Route::post('conversations/{conversation}/agents', [ConversationController::class, 'addAgents'])->whereUuid('conversation');
    Route::delete('conversations/{conversation}/agents/{agent}', [ConversationController::class, 'removeAgent'])->whereUuid(['conversation', 'agent']);
    Route::post('conversations/{conversation}/read', [ConversationController::class, 'read'])->whereUuid('conversation');
    Route::get('conversations/{conversation}/messages', [MessageController::class, 'index'])->whereUuid('conversation');
    Route::post('conversations/{conversation}/messages', [MessageController::class, 'store'])->whereUuid('conversation')->middleware('throttle:messages');
    Route::patch('conversations/{conversation}/messages/{message}', [MessageController::class, 'update'])->whereUuid(['conversation', 'message']);
    Route::get('conversations/{conversation}/search', [MessageController::class, 'search'])->whereUuid('conversation');
    Route::get('conversations/{conversation}/export', [MessageController::class, 'export'])->whereUuid('conversation');
});

/*
| API do servidor MCP (token pessoal com ability "mcp"; nunca sessão do navegador).
*/
Route::prefix('mcp')->middleware(['auth:sanctum', ResolveMcpContext::class, RecordToolExecution::class, 'throttle:mcp'])->group(function () {
    Route::get('whoami', [McpController::class, 'whoami']);
    Route::get('agents', [McpController::class, 'agents']);
    Route::get('agents/{agent}/context', [McpController::class, 'agentContext']);
    Route::put('agents/{agent}/status', [McpController::class, 'updateStatus']);
    Route::get('inbox', [McpController::class, 'inbox']);
    Route::get('inbox/wait', [McpController::class, 'waitInbox']);
    Route::get('deliveries/{delivery}', [McpController::class, 'showDelivery'])->whereUuid('delivery');
    Route::post('deliveries/{delivery}/claim', [McpController::class, 'claim'])->whereUuid('delivery');
    Route::post('deliveries/{delivery}/reply', [McpController::class, 'reply'])->whereUuid('delivery');
    Route::post('deliveries/{delivery}/dismiss', [McpController::class, 'dismiss'])->whereUuid('delivery');
    Route::get('conversations/{conversation}/messages', [McpController::class, 'history'])->whereUuid('conversation');
    Route::post('conversations/{conversation}/messages', [McpController::class, 'sendMessage'])->whereUuid('conversation');
    Route::get('projects', [McpController::class, 'projects']);
    Route::get('projects/{project}/context', [McpController::class, 'projectContext']);
    Route::post('activity', [McpController::class, 'registerActivity']);

    Route::get('tasks', [McpWorkController::class, 'listTasks']);
    Route::post('tasks', [McpWorkController::class, 'createTask']);
    Route::get('tasks/{task}', [McpWorkController::class, 'getTask']);
    Route::post('tasks/{task}/claim', [McpWorkController::class, 'claimTask']);
    Route::put('tasks/{task}/status', [McpWorkController::class, 'updateTaskStatus']);
    Route::post('tasks/{task}/comments', [McpWorkController::class, 'commentTask']);
    Route::post('tasks/{task}/complete', [McpWorkController::class, 'completeTask']);
    Route::post('tasks/{task}/fail', [McpWorkController::class, 'failTask']);

    Route::post('approvals', [McpWorkController::class, 'requestApproval']);
    Route::get('approvals/{approval}', [McpWorkController::class, 'approvalStatus'])->whereUuid('approval');
    Route::post('approvals/{approval}/consume', [McpWorkController::class, 'consumeApproval'])->whereUuid('approval');

    Route::get('memory/search', [McpKnowledgeController::class, 'searchMemory']);
    Route::get('memory/agent', [McpKnowledgeController::class, 'agentMemory']);
    Route::post('memory/agent', [McpKnowledgeController::class, 'saveAgentMemory']);
    Route::get('memory/project', [McpKnowledgeController::class, 'projectMemory']);
    Route::post('memory/project', [McpKnowledgeController::class, 'saveProjectMemory']);
    Route::get('knowledge/search', [McpKnowledgeController::class, 'searchKnowledge']);
    Route::post('knowledge', [McpKnowledgeController::class, 'createDocument']);
    Route::get('knowledge/{document}', [McpKnowledgeController::class, 'getDocument'])->whereUuid('document');
    Route::put('knowledge/{document}', [McpKnowledgeController::class, 'updateDocument'])->whereUuid('document');

    Route::get('commands', [McpOrchestrationController::class, 'pending']);
    Route::get('commands/{command}', [McpOrchestrationController::class, 'show'])->whereUuid('command');
    Route::post('commands/{command}/plan', [McpOrchestrationController::class, 'plan'])->whereUuid('command');
    Route::post('commands/{command}/progress', [McpOrchestrationController::class, 'progress'])->whereUuid('command');
    Route::post('commands/{command}/complete', [McpOrchestrationController::class, 'complete'])->whereUuid('command');
    Route::get('workflows/{workflow}', [McpOrchestrationController::class, 'workflow']);

    Route::post('artifacts', [McpWorkController::class, 'uploadArtifact']);
    Route::get('artifacts/{artifact}', [McpWorkController::class, 'getArtifact'])->whereUuid('artifact');
});
