<?php

namespace App\Enums;

enum KycSecurityCheck: string
{
    case DOCUMENT_COMPLETE = 'document_complete';
    case DOCUMENT_AUTHENTIC = 'document_authentic';
    case NAME_MATCH = 'name_match';
    case ID_MATCH = 'id_match';
    case ID_CURRENT = 'id_current';

    public function label(): string
    {
        return match ($this) {
            self::DOCUMENT_COMPLETE => 'Document is clear and complete',
            self::DOCUMENT_AUTHENTIC => 'Document appears authentic and unaltered',
            self::NAME_MATCH => 'Name on ID matches the customer profile',
            self::ID_MATCH => 'ID type and last four digits match the submission',
            self::ID_CURRENT => 'ID is current (check expiry where applicable)',
        };
    }
}
