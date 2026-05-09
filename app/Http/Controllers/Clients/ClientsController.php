<?php

namespace App\Http\Controllers\Clients;

use App\Actions\Clients\CreateClient;
use App\Actions\Clients\DeleteClient;
use App\Actions\Clients\UpdateClient;
use App\Enums\ClientDocumentType;
use App\Enums\ClientType;
use App\Enums\ContactChannel;
use App\Http\Controllers\Controller;
use App\Http\Requests\Clients\StoreClientRequest;
use App\Http\Requests\Clients\UpdateClientRequest;
use App\Models\Client;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ClientsController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Client::class);

        $perPage = (int) min(100, max(10, (int) $request->integer('per_page', 25)));

        $clients = Client::query()
            ->search($request->string('q')->toString())
            ->orderByDesc('created_at')
            ->paginate($perPage)
            ->withQueryString()
            ->through(fn (Client $client) => $this->presentForListing($client));

        return Inertia::render('clients/index', [
            'clients' => $clients,
            'filters' => [
                'q' => (string) $request->string('q'),
            ],
            'options' => $this->options(),
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', Client::class);

        return Inertia::render('clients/create', [
            'options' => $this->options(),
        ]);
    }

    public function store(StoreClientRequest $request, CreateClient $createClient): RedirectResponse
    {
        $client = $createClient($request->validated(), $request->user());

        return redirect()
            ->route('clients.index')
            ->with('status', 'Cliente creado correctamente: '.$client->display_name);
    }

    public function show(Client $client, Request $request): Response
    {
        Gate::authorize('view', $client);

        return Inertia::render('clients/show', [
            'client' => $this->presentForShow($client, $request),
            'options' => $this->options(),
        ]);
    }

    public function edit(Client $client): Response
    {
        Gate::authorize('update', $client);

        return Inertia::render('clients/edit', [
            // Sin forceFull: edit ya requiere `clients.update`, así que la
            // función de minimización deja todo visible. Resuelve bloqueante #1
            // de la code-review (no leak para roles especiales con `update`
            // parcial en el futuro).
            'client' => $this->presentForShow($client, request()),
            'options' => $this->options(),
        ]);
    }

    public function update(UpdateClientRequest $request, Client $client, UpdateClient $updateClient): RedirectResponse
    {
        $updateClient($client, $request->validated(), $request->user());

        return redirect()
            ->route('clients.show', $client)
            ->with('status', 'Cliente actualizado.');
    }

    public function destroy(Client $client, DeleteClient $deleteClient): RedirectResponse
    {
        Gate::authorize('delete', $client);

        $deleteClient($client);

        return redirect()
            ->route('clients.index')
            ->with('status', 'Cliente eliminado.');
    }

    /**
     * Versión minimizada del cliente para listados (sec. 1.3 CLAUDE.md):
     * NUNCA exponer notes ni direcciones a ningún rol en el listado.
     *
     * @return array<string, mixed>
     */
    private function presentForListing(Client $client): array
    {
        $primary = $client->contacts()->where('is_primary', true)->first();

        return [
            'id' => $client->id,
            'type' => $client->type instanceof ClientType ? $client->type->value : $client->type,
            'display_name' => $client->display_name,
            'document_type' => $client->document_type instanceof ClientDocumentType
                ? $client->document_type->value
                : $client->document_type,
            'document_number' => $client->document_number,
            'primary_phone' => $primary?->phone,
            'primary_email' => $primary?->email,
            'created_at' => optional($client->created_at)->toIso8601String(),
            'notes' => null,
            'fiscal_address' => null,
            'notification_address' => null,
        ];
    }

    /**
     * Presentación para `clients/show` y `clients/edit`.
     *
     * Minimización por permiso (Art. 5.1.c RGPD):
     *  Sin `clients.update` ni `clients.delete`, se redactan a NULL todos los
     *  campos personales no estrictamente operativos:
     *      notes, fiscal_address, notification_address,
     *      birth_date, nationality, marital_status, profession.
     *  El admin (Gate::before) y los roles con `clients.update` o
     *  `clients.delete` ven todo. Esto resuelve el bloqueante #3 del audit.
     *
     * @return array<string, mixed>
     */
    private function presentForShow(Client $client, Request $request): array
    {
        $user = $request->user();
        $canSeeSensitive = $user !== null
            && ($user->can('clients.update') || $user->can('clients.delete'));

        $client->load('contacts');

        return [
            'id' => $client->id,
            'type' => $client->type instanceof ClientType ? $client->type->value : $client->type,
            'name' => $client->name,
            'surname' => $client->surname,
            'business_name' => $client->business_name,
            'display_name' => $client->display_name,
            'document_type' => $client->document_type instanceof ClientDocumentType
                ? $client->document_type->value
                : $client->document_type,
            'document_number' => $client->document_number,
            'birth_date' => $canSeeSensitive ? optional($client->birth_date)->toDateString() : null,
            'nationality' => $canSeeSensitive ? $client->nationality : null,
            'marital_status' => $canSeeSensitive ? $client->marital_status : null,
            'profession' => $canSeeSensitive ? $client->profession : null,
            'preferred_contact_channel' => $client->preferred_contact_channel instanceof ContactChannel
                ? $client->preferred_contact_channel->value
                : $client->preferred_contact_channel,
            'data_protection_notice_delivered_at' => optional($client->data_protection_notice_delivered_at)->toIso8601String(),
            'notes' => $canSeeSensitive ? $client->notes : null,
            'fiscal_address' => $canSeeSensitive ? $client->fiscal_address : null,
            'notification_address' => $canSeeSensitive ? $client->notification_address : null,
            'contacts' => $client->contacts->map(fn ($c) => [
                'id' => $c->id,
                'name' => $c->name,
                'role' => $c->role,
                'phone' => $c->phone,
                'email' => $c->email,
                'fax' => $c->fax,
                'company' => $c->company,
                'is_primary' => (bool) $c->is_primary,
            ])->all(),
            'created_at' => optional($client->created_at)->toIso8601String(),
            'updated_at' => optional($client->updated_at)->toIso8601String(),
        ];
    }

    /**
     * Catálogos para selects de formulario.
     *
     * @return array<string, array<int, array{value: string, label: string}>>
     */
    private function options(): array
    {
        return [
            'types' => array_map(
                fn (ClientType $t) => ['value' => $t->value, 'label' => $t->label()],
                ClientType::cases(),
            ),
            'document_types' => array_map(
                fn (ClientDocumentType $t) => ['value' => $t->value, 'label' => $t->label()],
                ClientDocumentType::cases(),
            ),
            'contact_channels' => array_map(
                fn (ContactChannel $c) => ['value' => $c->value, 'label' => $c->label()],
                ContactChannel::cases(),
            ),
        ];
    }
}
