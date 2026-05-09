<?php

namespace App\Support\Concerns;

use App\Services\Security\AuditLogger;
use Illuminate\Database\Eloquent\Model;

/**
 * Trait que graba audit_logs automáticamente al crear/actualizar/eliminar.
 *
 * Configuración por modelo:
 *   protected array $auditable = [
 *       'action_prefix' => 'client',         // prefijo de la acción audit
 *       'sensitive'     => ['notes', 'fiscal_address'], // campos cuyo diff NO se guarda
 *   ];
 *
 * El comportamiento real (composición de claves, redacción de campos) lo cubre
 * AuditLogObserverTest. Aquí solo se enchufan los hooks del Eloquent.
 *
 * @mixin Model
 */
trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(function (Model $model): void {
            app(AuditLogger::class)->recordModelEvent($model, 'created');
        });

        static::updated(function (Model $model): void {
            app(AuditLogger::class)->recordModelEvent($model, 'updated');
        });

        static::deleted(function (Model $model): void {
            app(AuditLogger::class)->recordModelEvent($model, 'deleted');
        });
    }

    /**
     * @return array{action_prefix?: string, sensitive?: array<int,string>}
     */
    public function auditableConfig(): array
    {
        /** @var array{action_prefix?: string, sensitive?: array<int,string>}|null $cfg */
        $cfg = property_exists($this, 'auditable') ? $this->auditable : null;

        return $cfg ?? [];
    }
}
