<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    /**
     * Catálogo completo de permisos del MVP.
     * Las restricciones contextuales (caso asignado, confidencialidad,
     * mismo cliente, ventana 24h…) se resuelven en Policies; aquí sólo
     * se declara el conjunto base que cada rol puede ejercer.
     *
     * @return list<string>
     */
    public static function permissionCatalog(): array
    {
        return [
            // Cases
            'cases.viewAny', 'cases.view', 'cases.create', 'cases.update',
            'cases.archive', 'cases.delete', 'cases.viewAll', 'cases.viewSensitive',

            // Clients
            'clients.viewAny', 'clients.view', 'clients.create', 'clients.update', 'clients.delete',

            // Documents
            'documents.view', 'documents.upload', 'documents.download', 'documents.delete',

            // Communications
            'communications.view', 'communications.create', 'communications.update', 'communications.delete',

            // Events
            'events.view', 'events.create', 'events.update', 'events.delete',

            // Tasks
            'tasks.view', 'tasks.create', 'tasks.update', 'tasks.assign',

            // Finance
            'finance.view', 'finance.update', 'finance.issueInvoice', 'finance.cancelInvoice',

            // LexNET — bandeja de notificaciones (importación ZIP manual).
            'lexnet.view', 'lexnet.upload', 'lexnet.acknowledge',
            'lexnet.link', 'lexnet.delete',

            // Email IMAP — sincronización por usuario.
            'email.use',

            // Cross-cutting
            'audit.view', 'users.manage', 'settings.manage',
        ];
    }

    /**
     * Mapeo rol → permisos (sec. 10 CLAUDE.md).
     * El rol admin se trata aparte: recibe TODOS los permisos automáticamente.
     *
     * @return array<string, list<string>>
     */
    public static function roleMatrix(): array
    {
        return [
            UserRole::Direccion->value => [
                'cases.viewAny', 'cases.view', 'cases.create', 'cases.update',
                'cases.archive', 'cases.delete', 'cases.viewAll', 'cases.viewSensitive',
                'clients.viewAny', 'clients.view', 'clients.create', 'clients.update', 'clients.delete',
                'documents.view', 'documents.upload', 'documents.download', 'documents.delete',
                'communications.view', 'communications.create', 'communications.update', 'communications.delete',
                'events.view', 'events.create', 'events.update', 'events.delete',
                'tasks.view', 'tasks.create', 'tasks.update', 'tasks.assign',
                'finance.view', 'finance.update', 'finance.issueInvoice', 'finance.cancelInvoice',
                'lexnet.view', 'lexnet.upload', 'lexnet.acknowledge', 'lexnet.link', 'lexnet.delete',
                'email.use',
                'audit.view',
            ],
            UserRole::Abogado->value => [
                'cases.viewAny', 'cases.view', 'cases.create', 'cases.update', 'cases.archive',
                'clients.viewAny', 'clients.view', 'clients.create', 'clients.update',
                'documents.view', 'documents.upload', 'documents.download',
                'communications.view', 'communications.create', 'communications.update',
                'events.view', 'events.create', 'events.update',
                'tasks.view', 'tasks.create', 'tasks.update',
                'finance.view',
                'lexnet.view', 'lexnet.upload', 'lexnet.acknowledge', 'lexnet.link',
                'email.use',
            ],
            UserRole::Administrativo->value => [
                'cases.viewAny', 'cases.view', 'cases.create', 'cases.update',
                'clients.viewAny', 'clients.view', 'clients.create', 'clients.update',
                'documents.view', 'documents.upload', 'documents.download',
                'communications.view', 'communications.create', 'communications.update',
                'events.view', 'events.create', 'events.update',
                'tasks.view', 'tasks.create', 'tasks.update',
                'finance.view',
                'lexnet.view', 'lexnet.upload', 'lexnet.acknowledge', 'lexnet.link',
                'email.use',
            ],
            UserRole::Contabilidad->value => [
                'cases.viewAny', 'cases.view',
                'clients.viewAny', 'clients.view',
                'documents.view', 'documents.upload', 'documents.download',
                'finance.view', 'finance.update', 'finance.issueInvoice', 'finance.cancelInvoice',
            ],
            UserRole::ColaboradorExterno->value => [
                'cases.view',
                // Fase 4: subida limitada a expedientes donde son responsables
                // (la restricción contextual la aplica DocumentPolicy via
                // CasePolicy::view, no este permiso).
                'documents.view', 'documents.upload', 'documents.download',
            ],
            UserRole::SoloLectura->value => [
                'cases.viewAny', 'cases.view',
                'clients.viewAny', 'clients.view',
                'documents.view',
                'communications.view',
                'events.view',
                'tasks.view',
                'lexnet.view',
            ],
        ];
    }

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::permissionCatalog() as $name) {
            Permission::findOrCreate($name, 'web');
        }

        $matrix = self::roleMatrix();

        foreach (UserRole::cases() as $role) {
            $roleModel = Role::findOrCreate($role->value, 'web');

            if ($role === UserRole::Admin) {
                $roleModel->syncPermissions(self::permissionCatalog());

                continue;
            }

            $roleModel->syncPermissions($matrix[$role->value] ?? []);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
