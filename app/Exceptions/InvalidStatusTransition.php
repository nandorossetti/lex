<?php

namespace App\Exceptions;

use App\Enums\CaseStatus;
use RuntimeException;

/**
 * Lanzada por la máquina de estados del expediente cuando se intenta
 * transitar desde un estado prohibido (por ejemplo, salir de `archivado`).
 */
class InvalidStatusTransition extends RuntimeException
{
    public function __construct(CaseStatus $from, CaseStatus $to, ?string $extra = null)
    {
        $message = sprintf(
            'Transición de expediente prohibida: %s → %s.%s',
            $from->value,
            $to->value,
            $extra !== null ? ' '.$extra : '',
        );

        parent::__construct($message);
    }
}
