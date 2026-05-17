<?php

namespace App\Http\Controllers\Email;

use App\Enums\AuditAction;
use App\Http\Controllers\Controller;
use App\Models\EmailAttachment;
use App\Services\Security\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Descarga un adjunto del email. Solo funciona si el adjunto se ha
 * descargado al disco (es decir, si el email se ha vinculado a un
 * expediente — antes de eso, los binarios no existen aún).
 */
class AttachmentDownloadController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function __invoke(Request $request, EmailAttachment $attachment): StreamedResponse
    {
        $message = $attachment->message;
        Gate::authorize('downloadAttachment', $message);

        abort_if($attachment->storage_disk === null || $attachment->storage_path === null, 404);

        $disk = Storage::disk($attachment->storage_disk);
        abort_unless($disk->exists($attachment->storage_path), 404);

        $this->audit->record(
            AuditAction::EmailAttachmentDownloaded,
            $message,
            [],
            [],
            [
                'email_message_id' => $message->id,
                'attachment_id' => $attachment->id,
                'filename' => $attachment->filename,
            ],
            $request->user()?->getKey(),
        );

        return $disk->download(
            $attachment->storage_path,
            $attachment->filename,
            ['Content-Type' => $attachment->mime_type],
        );
    }
}
