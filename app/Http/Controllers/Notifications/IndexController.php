<?php

namespace App\Http\Controllers\Notifications;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class IndexController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();

        $notifications = $user
            ? $user->notifications()->latest()->limit(50)->get()
            : collect();

        return Inertia::render('notifications/index', [
            'notifications' => $notifications->map(function ($n) {
                return [
                    'id' => $n->id,
                    'type' => $n->type,
                    'data' => $n->data,
                    'read_at' => optional($n->read_at)->toIso8601String(),
                    'created_at' => optional($n->created_at)->toIso8601String(),
                ];
            })->all(),
        ]);
    }
}
