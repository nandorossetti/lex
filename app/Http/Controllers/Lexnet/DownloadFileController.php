<?php

namespace App\Http\Controllers\Lexnet;

use App\Enums\AuditAction;
use App\Http\Controllers\Controller;
use App\Models\LexnetNotificationFile;
use App\Services\Security\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Descarga un archivo individual del paquete LexNET. La autorización
 * delega en `LexnetNotificationPolicy::downloadFile` (que valida
 * `lexnet.view`); cada descarga se audita para trazabilidad.
 */
class DownloadFileController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function __invoke(Request $request, LexnetNotificationFile $file): StreamedResponse
    {
        $notification = $file->notification;
        Gate::authorize('downloadFile', $notification);

        $disk = Storage::disk($file->storage_disk);
        abort_unless($disk->exists($file->storage_path), 404);

        $this->audit->record(
            AuditAction::LexnetFileDownloaded,
            $notification,
            [],
            [],
            [
                'lexnet_id' => $notification->id,
                'file_id' => $file->id,
                'kind' => $file->kind->value,
                'filename' => $file->original_filename,
            ],
            $request->user()?->getKey(),
        );

        return $disk->download($file->storage_path, $file->original_filename, [
            'Content-Type' => $file->mime_type,
        ]);
    }
}
