<?php

namespace App\Logging\Taps;

use App\Logging\AnthropicRedactionProcessor;
use Illuminate\Log\Logger;

/**
 * Tap que enchufa `AnthropicRedactionProcessor` al `Monolog\Logger`
 * subyacente del canal `anthropic`. Laravel invoca `__invoke($logger)`
 * durante la configuración del canal.
 *
 * Importante: el processor debe registrarse a nivel del Logger
 * (no por handler), porque en Monolog 3 los processors del Logger se
 * aplican a TODOS los registros antes de que cualquier handler los
 * formatee. Hacerlo a nivel de handler es opcional y solo cubre ese
 * handler — al pasar un mismo registro a varios handlers (stack), no
 * todos lo redactarían.
 */
class ApplyAnthropicRedaction
{
    public function __invoke(Logger $logger): void
    {
        $logger->getLogger()->pushProcessor(new AnthropicRedactionProcessor);
    }
}
