<?php

namespace App\Enums;

enum AuditAction: string
{
    // Auth
    case AuthLogin = 'auth.login';
    case AuthLogout = 'auth.logout';
    case AuthFailed = 'auth.failed';

    // Permission / users
    case PermissionChanged = 'permission.changed';
    case UserCreated = 'user.created';
    case UserUpdated = 'user.updated';
    case UserDeleted = 'user.deleted';

    // Clients
    case ClientCreated = 'client.created';
    case ClientUpdated = 'client.updated';
    case ClientDeleted = 'client.deleted';

    // Cases
    case CaseCreated = 'case.created';
    case CaseUpdated = 'case.updated';
    case CaseStatusChanged = 'case.status_changed';
    case CaseArchived = 'case.archived';
    case CaseViewedSensitive = 'case.viewed_sensitive';
    case CaseAccessPasswordSet = 'case.access_password_set';
    case CaseAccessUnlocked = 'case.access_unlocked';
    case CaseAccessUnlockFailed = 'case.access_unlock_failed';
    case CaseAccessPasswordReset = 'case.access_password_reset';

    // Case parties
    case CasePartyCreated = 'case_party.created';
    case CasePartyUpdated = 'case_party.updated';
    case CasePartyDeleted = 'case_party.deleted';

    // Proceedings
    case ProceedingCreated = 'proceeding.created';
    case ProceedingUpdated = 'proceeding.updated';
    case ProceedingDeleted = 'proceeding.deleted';

    // Courts (catálogo público pero gestionado)
    case CourtCreated = 'court.created';
    case CourtUpdated = 'court.updated';
    case CourtDeleted = 'court.deleted';

    // Documents
    case DocumentUploaded = 'document.uploaded';
    case DocumentViewed = 'document.viewed';
    case DocumentDownloaded = 'document.downloaded';
    case DocumentVersionUploaded = 'document.version_uploaded';
    case DocumentDeleted = 'document.deleted';
    case DocumentAccessDenied = 'document.access_denied';
    case DocumentOcrCompleted = 'document.ocr_completed';
    case DocumentOcrFailed = 'document.ocr_failed';

    // Communications
    case CommunicationCreated = 'communication.created';
    case CommunicationUpdated = 'communication.updated';
    case CommunicationDeleted = 'communication.deleted';

    // Events / tasks
    case EventCreated = 'event.created';
    case EventUpdated = 'event.updated';
    case TaskCreated = 'task.created';
    case TaskUpdated = 'task.updated';
    case TaskCompleted = 'task.completed';
    case TaskReassigned = 'task.reassigned';

    // Finance
    case ProvisionCreated = 'provision.created';
    case ProvisionUpdated = 'provision.updated';
    case PaymentCreated = 'payment.created';
    case PaymentUpdated = 'payment.updated';
    case PaymentDeleted = 'payment.deleted';
    case ExpenseCreated = 'expense.created';
    case InvoiceCreated = 'invoice.created';
    case InvoiceIssued = 'invoice.issued';
    case InvoiceCancelled = 'invoice.cancelled';

    // Misc
    case ExportCreated = 'export.created';
    case ImportCreated = 'import.created';
    case ImportExecuted = 'import.executed';

    public function label(): string
    {
        return match ($this) {
            self::AuthLogin => 'Inicio de sesión',
            self::AuthLogout => 'Cierre de sesión',
            self::AuthFailed => 'Intento de inicio fallido',
            self::PermissionChanged => 'Cambio de permisos',
            self::UserCreated => 'Usuario creado',
            self::UserUpdated => 'Usuario actualizado',
            self::UserDeleted => 'Usuario eliminado',
            self::ClientCreated => 'Cliente creado',
            self::ClientUpdated => 'Cliente actualizado',
            self::ClientDeleted => 'Cliente eliminado',
            self::CaseCreated => 'Expediente creado',
            self::CaseUpdated => 'Expediente actualizado',
            self::CaseStatusChanged => 'Cambio de estado de expediente',
            self::CaseArchived => 'Expediente archivado',
            self::CaseViewedSensitive => 'Visualización de expediente sensible',
            self::CaseAccessPasswordSet => 'Contraseña de expediente establecida',
            self::CaseAccessUnlocked => 'Expediente desbloqueado',
            self::CaseAccessUnlockFailed => 'Intento fallido de desbloqueo',
            self::CaseAccessPasswordReset => 'Contraseña de expediente reseteada',
            self::CasePartyCreated => 'Parte añadida al expediente',
            self::CasePartyUpdated => 'Parte actualizada',
            self::CasePartyDeleted => 'Parte eliminada',
            self::ProceedingCreated => 'Procedimiento creado',
            self::ProceedingUpdated => 'Procedimiento actualizado',
            self::ProceedingDeleted => 'Procedimiento eliminado',
            self::CourtCreated => 'Juzgado creado',
            self::CourtUpdated => 'Juzgado actualizado',
            self::CourtDeleted => 'Juzgado eliminado',
            self::DocumentUploaded => 'Documento subido',
            self::DocumentViewed => 'Documento visualizado',
            self::DocumentDownloaded => 'Documento descargado',
            self::DocumentVersionUploaded => 'Nueva versión de documento',
            self::DocumentDeleted => 'Documento eliminado',
            self::DocumentAccessDenied => 'Acceso a documento denegado',
            self::DocumentOcrCompleted => 'OCR completado',
            self::DocumentOcrFailed => 'OCR fallido',
            self::CommunicationCreated => 'Comunicación registrada',
            self::CommunicationUpdated => 'Comunicación actualizada',
            self::CommunicationDeleted => 'Comunicación eliminada',
            self::EventCreated => 'Evento creado',
            self::EventUpdated => 'Evento actualizado',
            self::TaskCreated => 'Tarea creada',
            self::TaskUpdated => 'Tarea actualizada',
            self::TaskCompleted => 'Tarea completada',
            self::TaskReassigned => 'Tarea reasignada',
            self::ProvisionCreated => 'Provisión registrada',
            self::ProvisionUpdated => 'Provisión actualizada',
            self::PaymentCreated => 'Pago registrado',
            self::PaymentUpdated => 'Pago actualizado',
            self::PaymentDeleted => 'Pago eliminado',
            self::ExpenseCreated => 'Gasto registrado',
            self::InvoiceCreated => 'Factura creada',
            self::InvoiceIssued => 'Factura emitida',
            self::InvoiceCancelled => 'Factura anulada',
            self::ExportCreated => 'Exportación generada',
            self::ImportCreated => 'Importación creada',
            self::ImportExecuted => 'Importación ejecutada',
        };
    }
}
