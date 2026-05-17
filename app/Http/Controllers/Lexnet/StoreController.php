<?php

namespace App\Http\Controllers\Lexnet;

use App\Http\Controllers\Controller;
use App\Http\Requests\Lexnet\ImportZipRequest;
use App\Services\Lexnet\LexnetZipImporter;
use Illuminate\Http\RedirectResponse;
use RuntimeException;

/**
 * Importa un paquete LexNET (ZIP). El servicio se encarga del parser y de
 * la idempotencia: si el ZIP ya estaba subido devolvemos al usuario al
 * detalle existente con un aviso.
 */
class StoreController extends Controller
{
    public function __invoke(ImportZipRequest $request, LexnetZipImporter $importer): RedirectResponse
    {
        $upload = $request->file('package');
        $user = $request->user();

        try {
            $result = $importer->importUpload($upload, $user);
        } catch (RuntimeException $e) {
            return back()
                ->withErrors(['package' => $e->getMessage()])
                ->withInput();
        }

        $notification = $result['notification'];

        $flash = $result['created']
            ? 'Notificación importada correctamente.'
            : 'El paquete ya estaba importado: te llevamos a la notificación existente.';

        return redirect()
            ->route('lexnet.show', $notification)
            ->with('status', $flash);
    }
}
