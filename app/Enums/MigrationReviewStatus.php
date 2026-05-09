<?php

namespace App\Enums;

/**
 * Estado de revisión de migración para expedientes importados desde papel/Excel
 * (CLAUDE.md sec. 16). Sólo aplica a `cases.migration_review_status`.
 */
enum MigrationReviewStatus: string
{
    case NotMigrated = 'not_migrated';
    case DataImported = 'data_imported';
    case DocumentsPending = 'documents_pending';
    case DocumentsImported = 'documents_imported';
    case ReviewPending = 'review_pending';
    case Reviewed = 'reviewed';
    case Incident = 'incident';

    public function label(): string
    {
        return match ($this) {
            self::NotMigrated => 'No migrado',
            self::DataImported => 'Datos importados',
            self::DocumentsPending => 'Documentos pendientes',
            self::DocumentsImported => 'Documentos importados',
            self::ReviewPending => 'Revisión pendiente',
            self::Reviewed => 'Revisado',
            self::Incident => 'Incidencia',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $s) => $s->value, self::cases());
    }
}
