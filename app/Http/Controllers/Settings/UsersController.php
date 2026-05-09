<?php

namespace App\Http\Controllers\Settings;

use App\Enums\AuditAction;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\Users\StoreUserRequest;
use App\Http\Requests\Settings\Users\UpdateUserRequest;
use App\Models\User;
use App\Services\Security\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;

class UsersController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request): Response
    {
        $request->user()?->can('manageUsers') === true ?: abort(403);

        $users = User::query()
            ->with('roles:id,name')
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();

        return Inertia::render('settings/users/index', [
            'users' => $users,
            'available_roles' => Role::query()->orderBy('name')->pluck('name'),
            'role_labels' => collect(UserRole::cases())->mapWithKeys(
                fn (UserRole $r) => [$r->value => $r->label()]
            ),
        ]);
    }

    public function store(StoreUserRequest $request): RedirectResponse
    {
        $data = $request->validated();
        /** @var array<int,string> $roles */
        $roles = $data['roles'];

        $user = DB::transaction(function () use ($data, $roles): User {
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
                'is_active' => $data['is_active'] ?? true,
            ]);

            $user->syncRoles($roles);

            return $user;
        });

        $this->audit->record(AuditAction::PermissionChanged, $user, metadata: [
            'roles' => $roles,
            'reason' => 'user.created',
        ]);

        return redirect()->route('settings.users.index')
            ->with('status', 'Usuario creado.');
    }

    public function update(UpdateUserRequest $request, User $user): RedirectResponse
    {
        $data = $request->validated();
        /** @var array<int,string> $roles */
        $roles = $data['roles'];
        $previousRoles = $user->roles()->pluck('name')->all();

        DB::transaction(function () use ($user, $data, $roles): void {
            $payload = [
                'name' => $data['name'],
                'email' => $data['email'],
                'is_active' => $data['is_active'] ?? $user->is_active,
            ];

            if (! empty($data['password'])) {
                $payload['password'] = $data['password'];
            }

            if (($data['is_active'] ?? true) === false && $user->disabled_at === null) {
                $payload['disabled_at'] = now();
            } elseif (($data['is_active'] ?? true) === true) {
                $payload['disabled_at'] = null;
            }

            $user->update($payload);
            $user->syncRoles($roles);
        });

        if ($previousRoles !== $roles) {
            $this->audit->record(AuditAction::PermissionChanged, $user, metadata: [
                'old_roles' => $previousRoles,
                'new_roles' => $roles,
            ]);
        }

        return redirect()->route('settings.users.index')
            ->with('status', 'Usuario actualizado.');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        $request->user()?->can('manageUsers') === true ?: abort(403);

        if ($this->isLastActiveAdmin($user)) {
            return back()->withErrors([
                'user' => 'No se puede eliminar al último administrador activo.',
            ]);
        }

        $user->delete();

        return redirect()->route('settings.users.index')
            ->with('status', 'Usuario eliminado.');
    }

    private function isLastActiveAdmin(User $user): bool
    {
        if (! $user->hasRole(UserRole::Admin->value)) {
            return false;
        }

        return User::query()
            ->whereHas('roles', fn ($q) => $q->where('name', UserRole::Admin->value))
            ->where('is_active', true)
            ->whereNull('disabled_at')
            ->count() <= 1;
    }
}
