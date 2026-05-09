<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;
use Symfony\Component\Mime\MimeTypes;

/**
 * Bloquea la subida cuando el mime real del fichero no coincide con su
 * extensión declarada (ej.: PDF disfrazado de .txt).
 *
 * No reemplaza a `mimetypes:` ni a `mimes:` — se usa tras éstos para detectar
 * masquerades específicos (CLAUDE.md sec. 12: control de mime/extensión en
 * uploads).
 */
class MimeMatchesExtension implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile) {
            return;
        }

        $declaredExt = strtolower($value->getClientOriginalExtension());
        if ($declaredExt === '') {
            return;
        }

        $realMime = (string) $value->getMimeType();
        if ($realMime === '') {
            return;
        }

        $expectedExtensions = MimeTypes::getDefault()->getExtensions($realMime);
        if (empty($expectedExtensions)) {
            // Mime desconocido para Symfony: no podemos comparar — se delega
            // a la regla `mimetypes:` para rechazarlo si no está en la lista.
            return;
        }

        $expectedExtensions = array_map('strtolower', $expectedExtensions);

        if (! in_array($declaredExt, $expectedExtensions, true)) {
            $fail('El tipo MIME del archivo no coincide con su extensión.');
        }
    }
}
