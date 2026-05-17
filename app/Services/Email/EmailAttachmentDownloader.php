<?php

namespace App\Services\Email;

use App\Models\EmailMessage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Persiste en disco los adjuntos descubiertos en una llamada IMAP.
 *
 * El sync inicial usa `setFetchBody(false)` por rapidez, lo que hace
 * que webklex NO descubra los adjuntos del MIME. Por eso la verdad
 * sobre cuántos adjuntos tiene un email solo la conocemos cuando
 * pedimos su cuerpo completo (al abrirlo). Este servicio reconcilia
 * los registros `email_attachments` con los adjuntos reales que vienen
 * de un `MailboxMessageDetails` y guarda los binarios.
 */
class EmailAttachmentDownloader
{
    public function __construct(
        private readonly MailboxClientInterface $client,
    ) {}

    /**
     * Conveniencia: descarga adjuntos haciendo un fetch IMAP propio
     * (usado por `EmailLinker` cuando no tiene el detail a mano).
     */
    public function ensureDownloaded(EmailMessage $message): bool
    {
        $message->loadMissing(['account', 'attachments']);

        $details = $this->client->fetchMessageDetails(
            $message->account,
            (int) $message->imap_uid,
        );

        if (empty($details->attachments)) {
            return false;
        }

        $this->persistAttachments($message, $details->attachments);

        return true;
    }

    /**
     * Persiste los adjuntos ya descargados en un `MailboxMessageDetails`
     * que el caller ha obtenido por otra vía. Idempotente: si un
     * adjunto ya tiene `storage_path` con el mismo checksum, no se
     * re-descarga ni se duplica.
     *
     * @param  list<MailboxAttachment>  $attachments
     */
    public function persistAttachments(EmailMessage $message, array $attachments): void
    {
        $message->loadMissing('attachments');

        DB::transaction(function () use ($message, $attachments) {
            $year = now()->format('Y');
            $month = now()->format('m');
            $base = sprintf('email/%s/%s/%d', $year, $month, $message->id);

            $existing = $message->attachments()->get()->values();
            $disk = Storage::disk('local_private');

            foreach ($attachments as $i => $att) {
                $checksum = hash('sha256', $att->content);

                // Tamaño REAL del binario decodificado. `$att->sizeBytes`
                // viene del header MIME (tamaño base64) y NO coincide
                // con lo que se escribe en disco — si lo usáramos como
                // Content-Length el navegador descartaría el archivo
                // como truncado.
                $realSize = strlen($att->content);

                // 1. ¿Tenemos ya un attachment para este índice?
                $attachment = $existing->get($i);

                // 2. Si está y su checksum coincide y tiene
                //    storage_path, no hacer nada (idempotencia).
                if (
                    $attachment !== null
                    && $attachment->storage_path !== null
                    && $attachment->checksum === $checksum
                    && $disk->exists($attachment->storage_path)
                ) {
                    continue;
                }

                $relative = $base.'/'.Str::uuid()->toString().'_'.$this->safeFilename($att->filename);
                $disk->put($relative, $att->content);

                if ($attachment === null) {
                    $attachment = $message->attachments()->create([
                        'filename' => $att->filename,
                        'mime_type' => $att->mimeType,
                        'size_bytes' => $realSize,
                        'is_inline' => $att->isInline,
                    ]);
                }

                $attachment->fill([
                    'filename' => $att->filename,
                    'mime_type' => $att->mimeType,
                    'size_bytes' => $realSize,
                    'is_inline' => $att->isInline,
                    'content_id' => $att->contentId,
                    'storage_disk' => 'local_private',
                    'storage_path' => $relative,
                    'checksum' => $checksum,
                ])->save();
            }

            // Solo cuentan como "adjuntos del usuario" los NO inline
            // — las imágenes embebidas (cid:) son parte del cuerpo
            // HTML y no deben aparecer en la lista de adjuntos ni en
            // el icono de la bandeja.
            $real = $message->attachments()->where('is_inline', false)->count();
            $message->update([
                'attachments_count' => $real,
                'has_attachments' => $real > 0,
            ]);
        });

        $message->setRelation('attachments', $message->attachments()->get());
    }

    private function safeFilename(string $name): string
    {
        $name = preg_replace('/[^A-Za-z0-9._-]/', '_', $name) ?? 'attachment';

        return Str::limit($name, 120, '');
    }
}
