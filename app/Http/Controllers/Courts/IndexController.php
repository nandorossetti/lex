<?php

namespace App\Http\Controllers\Courts;

use App\Enums\Jurisdiction;
use App\Http\Controllers\Controller;
use App\Models\Court;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class IndexController extends Controller
{
    public function __invoke(Request $request): Response
    {
        Gate::authorize('viewAny', Court::class);

        $perPage = (int) min(100, max(10, (int) $request->integer('per_page', 50)));

        $courts = Court::query()
            ->search($request->string('q')->toString())
            ->orderBy('name')
            ->paginate($perPage)
            ->withQueryString()
            ->through(fn (Court $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'type' => $c->type,
                'jurisdiction' => $c->jurisdiction instanceof Jurisdiction
                    ? $c->jurisdiction->value
                    : $c->jurisdiction,
                'city' => $c->city,
                'judicial_district' => $c->judicial_district,
            ]);

        return Inertia::render('courts/index', [
            'courts' => $courts,
            'filters' => [
                'q' => (string) $request->string('q'),
            ],
            'options' => [
                'jurisdictions' => array_map(
                    fn (Jurisdiction $j) => ['value' => $j->value, 'label' => $j->label()],
                    Jurisdiction::cases(),
                ),
            ],
            'permissions' => [
                'canCreate' => $request->user()?->can('create', Court::class) === true,
            ],
        ]);
    }
}
