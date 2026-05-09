<?php

namespace App\Services\Security;

use App\Enums\AuditAction;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Servicio centralizado de auditoría.
 *
 * Esqueleto de Fase 1 — la lógica de redacción de campos sensibles y
 * registro de diffs se completa via TDD en F1.7 (AuditLogObserverTest).
 */
class AuditLogger
{
    public function __construct(private readonly ?Request $request = null) {}

    public function record(string|AuditAction $action, ?Model $entity = null, array $old = [], array $new = [], array $metadata = [], ?int $userId = null): ?AuditLog
    {
        $actionString = $action instanceof AuditAction ? $action->value : $action;

        try {
            return AuditLog::create([
                'user_id' => $userId ?? Auth::id() ?? $this->inferUserIdFromEntity($entity),
                'action' => $actionString,
                'entity_type' => $entity ? $entity::class : null,
                'entity_id' => $entity?->getKey(),
                'ip_address' => $this->resolveIp(),
                'user_agent' => $this->resolveUserAgent(),
                'old_values' => $old !== [] ? $old : null,
                'new_values' => $new !== [] ? $new : null,
                'metadata' => $metadata !== [] ? $metadata : null,
            ]);
        } catch (Throwable $e) {
            Log::warning('AuditLogger.record failed', [
                'action' => $actionString,
                'entity' => $entity ? $entity::class : null,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * If the entity is a User, fall back to its id when Auth::id() is null
     * (e.g. inside the Logout event, where the session has already been cleared).
     *
     * Skip the inference when the user is being deleted ($entity->exists === false):
     * the row has already been removed and the FK from audit_logs would dangle.
     */
    private function inferUserIdFromEntity(?Model $entity): ?int
    {
        if ($entity instanceof User && $entity->exists) {
            return $entity->getKey();
        }

        return null;
    }

    /**
     * Disparado por el trait Auditable.
     *
     * @param  string  $event  uno de: created | updated | deleted
     */
    public function recordModelEvent(Model $model, string $event): ?AuditLog
    {
        $config = method_exists($model, 'auditableConfig') ? $model->auditableConfig() : [];
        /** @var string $prefix */
        $prefix = $config['action_prefix'] ?? strtolower(class_basename($model));
        /** @var array<int,string> $sensitive */
        $sensitive = $config['sensitive'] ?? [];
        // Eloquent housekeeping fields no aportan en logs; se filtran siempre.
        $sensitive = array_unique(array_merge($sensitive, ['created_at', 'updated_at', 'remember_token']));

        $action = "{$prefix}.{$event}";
        $old = [];
        $new = [];

        switch ($event) {
            case 'created':
                // Minimización: en creación, la fila ya existe en su tabla;
                // duplicar PII en audit_logs amplía superficie de exposición.
                // Solo guardamos las claves de `created_log_keys` (whitelist).
                /** @var array<int,string> $whitelist */
                $whitelist = $config['created_log_keys'] ?? [];
                $attrs = $model->getAttributes();
                $new = [];
                foreach ($whitelist as $key) {
                    if (array_key_exists($key, $attrs)) {
                        $new[$key] = $attrs[$key];
                    }
                }
                // Si la whitelist está vacía o ningún campo coincide, registramos
                // el hecho con new_values=null (entity_id basta para forensics).
                if ($new === []) {
                    return $this->record($action, $model, [], []);
                }
                break;

            case 'updated':
                $changes = $model->getChanges();
                $original = [];
                foreach (array_keys($changes) as $key) {
                    $original[$key] = $model->getRawOriginal($key);
                }
                $new = $this->stripSensitive($changes, $sensitive);
                $old = $this->stripSensitive($original, $sensitive);
                if ($new === []) {
                    return null;
                }
                break;

            case 'deleted':
                $old = $this->stripSensitive($model->getOriginal(), $sensitive);
                if ($old === []) {
                    return null;
                }
                break;

            default:
                return null;
        }

        return $this->record($action, $model, $old, $new);
    }

    /**
     * @param  array<string,mixed>  $attributes
     * @param  array<int,string>  $sensitive
     * @return array<string,mixed>
     */
    private function stripSensitive(array $attributes, array $sensitive): array
    {
        foreach ($sensitive as $key) {
            unset($attributes[$key]);
        }

        return $attributes;
    }

    private function resolveIp(): ?string
    {
        return $this->request?->ip() ?? request()?->ip();
    }

    private function resolveUserAgent(): ?string
    {
        return $this->request?->userAgent() ?? request()?->userAgent();
    }
}
