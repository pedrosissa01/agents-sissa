<?php

namespace App\Enums;

/** Operações sensíveis que exigem aprovação humana (especificação, seção 20). */
enum ApprovalAction: string
{
    case Deploy = 'deploy';
    case DeleteFiles = 'delete_files';
    case DeleteRecords = 'delete_records';
    case ProductionDatabase = 'production_db';
    case SendEmail = 'send_email';
    case CommercialMessage = 'commercial_message';
    case SocialPost = 'social_post';
    case Financial = 'financial';
    case Purchase = 'purchase';
    case Infrastructure = 'infrastructure';
    case PrivilegedCommand = 'privileged_command';
    case PaidProvider = 'paid_provider';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Deploy => 'Deploy em produção',
            self::DeleteFiles => 'Exclusão de arquivos',
            self::DeleteRecords => 'Exclusão de registros',
            self::ProductionDatabase => 'Alteração em banco de produção',
            self::SendEmail => 'Envio de e-mail',
            self::CommercialMessage => 'Mensagem comercial',
            self::SocialPost => 'Publicação em redes sociais',
            self::Financial => 'Alteração financeira',
            self::Purchase => 'Compra',
            self::Infrastructure => 'Alteração de infraestrutura',
            self::PrivilegedCommand => 'Comando privilegiado',
            self::PaidProvider => 'Uso de provedor pago',
            self::Other => 'Outra operação sensível',
        };
    }
}
