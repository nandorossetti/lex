<?php

namespace App\Http\Controllers\Email;

use App\Http\Controllers\Controller;
use App\Models\EmailAttachment;
use App\Services\Email\EmailAttachmentDownloader;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Sirve un adjunto de email INLINE para previsualizarlo en navegador
 * (iframe para PDF, <img> para imágenes). Si el binario todavía no
 * está en disco, lo descarga desde IMAP al vuelo.
 */
class AttachmentPreviewController extends Controller
{
    public function __construct(
        private readonly EmailAttachmentDownloader $downloader,
    ) {}

    public function __invoke(Request $request, EmailAttachment $attachment): StreamedResponse
    {
        $message = $attachment->message;
        Gate::authorize('downloadAttachment', $message);

        if ($attachment->storage_path === null || $attachment->storage_disk === null) {
            try {
                $this->downloader->ensureDownloaded($message);
            } catch (Throwable $e) {
                abort(503, 'No se pudo descargar el adjunto: '.$e->getMessage());
            }
            $attachment->refresh();
        }

        abort_if($attachment->storage_path === null, 404);

        $disk = Storage::disk($attachment->storage_disk);
        abort_unless($disk->exists($attachment->storage_path), 404);

        // Tamaño REAL del archivo en disco (no el del modelo, que
        // puede llegar inflado desde el header MIME y truncar el PDF
        // al navegador).
        $realSize = (int) $disk->size($attachment->storage_path);

        $response = new StreamedResponse(function () use ($disk, $attachment): void {
            $stream = $disk->readStream($attachment->storage_path);
            if ($stream === null) {
                return;
            }
            fpassthru($stream);
            if (is_resource($stream)) {
                fclose($stream);
            }
        });

        $response->headers->set('Content-Type', $attachment->mime_type ?: 'application/octet-stream');
        $response->headers->set('Content-Length', (string) $realSize);
        $response->headers->set(
            'Content-Disposition',
            'inline; filename="'.addslashes($attachment->filename).'"',
        );
        $response->headers->set('Cache-Control', 'no-store, max-age=0');
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }
}
