<?php

namespace App\Http\Controllers\Notifications;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class MarkReadController extends Controller
{
    public function __invoke(Request $request, string $notification): RedirectResponse
    {
        $user = $request->user();
        if ($user === null) {
            abort(401);
        }

        $row = $user->notifications()->whereKey($notification)->first();
        if ($row === null) {
            abort(404);
        }

        $row->markAsRead();

        return back()->with('status', 'Notificación marcada como leída.');
    }
}
