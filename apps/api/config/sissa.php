<?php

return [
    // Usuário proprietário inicial (comando sissa:create-owner). Opcional.
    'owner' => [
        'name' => env('SISSA_OWNER_NAME'),
        'email' => env('SISSA_OWNER_EMAIL'),
        'password' => env('SISSA_OWNER_PASSWORD'),
    ],

    // Disco dos artefatos/anexos (artifacts | artifacts_s3).
    'artifacts_disk' => env('ARTIFACTS_DISK', 'artifacts'),
    'artifact_max_kb' => (int) env('ARTIFACT_MAX_KB', 20480),
    // Cota total de artefatos por organização (MB).
    'artifact_quota_mb' => (int) env('SISSA_ARTIFACT_QUOTA_MB', 5120),
    // PDFs importados para a base de conhecimento (KB) — extração roda na requisição.
    'pdf_import_max_kb' => (int) env('SISSA_PDF_IMPORT_MAX_KB', 10240),

    // Diretório dos backups gerados pelo serviço "backup" do Compose.
    'backups_path' => env('SISSA_BACKUPS_PATH', is_dir('/var/www/storage') ? '/var/www/storage/backups' : storage_path('backups')),

    // Prevenção de loops: tarefas criadas por agentes por hora, por organização.
    'max_agent_tasks_per_hour' => (int) env('SISSA_MAX_AGENT_TASKS_PER_HOUR', 30),
];
