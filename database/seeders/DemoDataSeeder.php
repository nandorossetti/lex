<?php

namespace Database\Seeders;

use App\Enums\CasePriority;
use App\Enums\CaseStatus;
use App\Enums\ClientType;
use App\Enums\ConfidentialityLevel;
use App\Enums\Jurisdiction;
use App\Enums\LegalArea;
use App\Enums\PartyRole;
use App\Enums\ProceedingPhase;
use App\Enums\UserRole;
use App\Models\CaseParty;
use App\Models\Client;
use App\Models\ClientContact;
use App\Models\Court;
use App\Models\LegalCase;
use App\Models\Proceeding;
use App\Models\User;
use App\Services\Cases\CaseNumberGenerator;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\PermissionRegistrar;

/**
 * Seeder de demostración con datos sintéticos pero realistas.
 *
 * Solo se ejecuta en local/testing y debe invocarse explícitamente:
 *   php artisan db:seed --class=DemoDataSeeder
 *
 * NO se integra en DatabaseSeeder::run() para no contaminar la suite de tests.
 *
 * Reglas de seguridad:
 *  - Nombres claramente ficticios (no coinciden con personas reales).
 *  - DNI/NIE/CIF con dígito de control válido pero sintéticos.
 *  - Emails siempre `@example.com` o `@lex.local`.
 *  - Teléfonos en rango +34 600 000 0XX (asignación reservada para ficción).
 *  - data_protection_notice_delivered_at = null (no falsificar consentimientos).
 */
class DemoDataSeeder extends Seeder
{
    private const TABLA_LETRAS_DNI = 'TRWAGMYFPDXBNJZSQVHLCKE';

    public function run(CaseNumberGenerator $numberGenerator): void
    {
        if (! App::environment(['local', 'testing'])) {
            $this->command?->warn('DemoDataSeeder solo se ejecuta en local/testing. Saltando.');

            return;
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // Login as admin para que los audit logs queden firmados.
        $admin = User::firstWhere('email', 'admin@lex.local');
        if (! $admin) {
            $this->command?->warn('No existe admin@lex.local. Ejecuta `php artisan db:seed` primero.');

            return;
        }
        Auth::loginUsingId($admin->id);

        $users = $this->seedUsers();
        $clients = $this->seedClients($admin, $users);
        $cases = $this->seedCases($numberGenerator, $admin, $users, $clients);
        $this->seedProceedings($cases);

        $this->command?->info(sprintf(
            'Demo poblada: %d usuarios extra, %d clientes, %d expedientes con %d partes y %d procedimientos.',
            count($users),
            count($clients),
            count($cases),
            CaseParty::count(),
            Proceeding::count(),
        ));
    }

    /**
     * @return array<string, User>
     */
    private function seedUsers(): array
    {
        $defs = [
            'direccion' => ['Lucía Dirección', 'direccion@lex.local', UserRole::Direccion],
            'abogado' => ['Carlos Abogado', 'abogado@lex.local', UserRole::Abogado],
            'abogado2' => ['Sara Abogada', 'sara@lex.local', UserRole::Abogado],
            'administrativo' => ['Marcos Administrativo', 'admin-staff@lex.local', UserRole::Administrativo],
            'contabilidad' => ['Ana Contabilidad', 'contabilidad@lex.local', UserRole::Contabilidad],
            'colaborador_externo' => ['Iván Colaborador', 'colaborador@lex.local', UserRole::ColaboradorExterno],
            'solo_lectura' => ['Eva Lectura', 'lectura@lex.local', UserRole::SoloLectura],
        ];

        $users = [];
        foreach ($defs as $key => [$name, $email, $role]) {
            $user = User::firstOrNew(['email' => $email]);
            $user->fill([
                'name' => $name,
                'password' => 'LexDemo2026!',
                'is_active' => true,
                'email_verified_at' => now(),
            ])->save();

            if (! $user->hasRole($role->value)) {
                $user->syncRoles([$role->value]);
            }

            $users[$key] = $user;
        }

        return $users;
    }

    /**
     * @param  array<string, User>  $users
     * @return list<Client>
     */
    private function seedClients(User $admin, array $users): array
    {
        $defs = [
            // Personas físicas con DNI válido sintético.
            ['type' => ClientType::PersonaFisica, 'name' => 'Marta Demo Uno', 'surname' => 'Pérez Pérez',
                'document_type' => 'dni', 'document_number' => self::dni(10000001),
                'birth_date' => '1985-04-12', 'nationality' => 'ES', 'profession' => 'Arquitecta',
                'phone' => '+34 600 000 011', 'email' => 'marta@example.com',
                'fiscal_address' => ['calle' => 'Calle Falsa 123', 'cp' => '28001', 'municipio' => 'Madrid', 'provincia' => 'Madrid', 'pais' => 'ES'],
                'notes' => 'Cliente recurrente desde 2023. Procedimientos civiles.',
                'default_confidentiality_level' => ConfidentialityLevel::Normal->value,
            ],
            ['type' => ClientType::PersonaFisica, 'name' => 'Juan Ficticio Dos', 'surname' => 'García López',
                'document_type' => 'dni', 'document_number' => self::dni(20000002),
                'birth_date' => '1972-09-30', 'nationality' => 'ES', 'profession' => 'Ingeniero',
                'phone' => '+34 600 000 022', 'email' => 'juan@example.com',
                'fiscal_address' => ['calle' => 'Avenida Inventada 5', 'cp' => '41001', 'municipio' => 'Sevilla', 'provincia' => 'Sevilla', 'pais' => 'ES'],
                'default_confidentiality_level' => ConfidentialityLevel::Normal->value,
            ],
            ['type' => ClientType::PersonaFisica, 'name' => 'Beatriz Demo Tres', 'surname' => 'Sánchez Ruiz',
                'document_type' => 'nie', 'document_number' => self::nie('X', 1234567),
                'birth_date' => '1990-01-15', 'nationality' => 'AR', 'profession' => 'Médica',
                'phone' => '+34 600 000 033', 'email' => 'beatriz@example.com',
                'fiscal_address' => ['calle' => 'Plaza Ficticia 1', 'cp' => '08001', 'municipio' => 'Barcelona', 'provincia' => 'Barcelona', 'pais' => 'ES'],
                'notes' => 'Asesoramiento extranjería. CONFIDENCIAL.',
                'default_confidentiality_level' => ConfidentialityLevel::Confidencial->value,
            ],
            ['type' => ClientType::PersonaFisica, 'name' => 'Diego Test Cuatro', 'surname' => 'Romero Vega',
                'document_type' => 'dni', 'document_number' => self::dni(30000003),
                'profession' => 'Comercial',
                'phone' => '+34 600 000 044',
                'default_confidentiality_level' => ConfidentialityLevel::Normal->value,
            ],

            // Persona jurídica con CIF válido.
            ['type' => ClientType::PersonaJuridica, 'business_name' => 'Promociones Demo Cinco S.L.',
                'document_type' => 'cif', 'document_number' => self::cif('B', 8000005),
                'phone' => '+34 600 000 055', 'email' => 'contacto@demo-cinco.example.com',
                'fiscal_address' => ['calle' => 'Polígono Ficticio s/n', 'cp' => '46001', 'municipio' => 'Valencia', 'provincia' => 'Valencia', 'pais' => 'ES'],
                'notes' => 'Asesoramiento mercantil continuo.',
                'default_confidentiality_level' => ConfidentialityLevel::Normal->value,
            ],
            ['type' => ClientType::PersonaJuridica, 'business_name' => 'Industrias Test Seis S.A.',
                'document_type' => 'cif', 'document_number' => self::cif('A', 9000006),
                'phone' => '+34 600 000 066', 'email' => 'legal@test-seis.example.com',
                'fiscal_address' => ['calle' => 'Calle Empresa 100', 'cp' => '50001', 'municipio' => 'Zaragoza', 'provincia' => 'Zaragoza', 'pais' => 'ES'],
                'default_confidentiality_level' => ConfidentialityLevel::Normal->value,
            ],
            ['type' => ClientType::PersonaJuridica, 'business_name' => 'Servicios Reservados Siete S.L.',
                'document_type' => 'cif', 'document_number' => self::cif('B', 7000007),
                'phone' => '+34 600 000 077',
                'notes' => 'Contrato de confidencialidad reforzada.',
                'default_confidentiality_level' => ConfidentialityLevel::MuyConfidencial->value,
            ],

            // Autónomo.
            ['type' => ClientType::Autonomo, 'name' => 'Pablo Autónomo Ocho', 'surname' => 'Mendoza Cruz',
                'document_type' => 'nif', 'document_number' => self::dni(40000004),
                'phone' => '+34 600 000 088', 'email' => 'pablo@example.com',
                'profession' => 'Fotógrafo',
                'default_confidentiality_level' => ConfidentialityLevel::Normal->value,
            ],

            // Comunidad de propietarios.
            ['type' => ClientType::ComunidadPropietarios, 'business_name' => 'Comunidad Demo Nueve C/ Inventada 22',
                'document_type' => 'cif', 'document_number' => self::cif('H', 6000008),
                'phone' => '+34 600 000 099',
                'fiscal_address' => ['calle' => 'Calle Inventada 22', 'cp' => '28010', 'municipio' => 'Madrid', 'provincia' => 'Madrid', 'pais' => 'ES'],
                'notes' => 'Reclamaciones por filtraciones, conflictos vecinales.',
                'default_confidentiality_level' => ConfidentialityLevel::Normal->value,
            ],

            // Administración.
            ['type' => ClientType::Administracion, 'business_name' => 'Ayuntamiento Ficticio (Demo)',
                'document_type' => 'cif', 'document_number' => self::cif('P', 5000009),
                'email' => 'asesoria@ayto-demo.example.com',
                'default_confidentiality_level' => ConfidentialityLevel::Normal->value,
            ],
        ];

        $clients = [];
        foreach ($defs as $def) {
            // phone/email viven en client_contacts; los extraemos del payload.
            $primaryPhone = $def['phone'] ?? null;
            $primaryEmail = $def['email'] ?? null;
            unset($def['phone'], $def['email']);

            $client = Client::firstOrCreate(
                [
                    'document_type' => $def['document_type'] ?? null,
                    'document_number' => $def['document_number'] ?? null,
                ],
                array_merge($def, [
                    'created_by' => $admin->id,
                    'data_protection_notice_delivered_at' => null,
                ]),
            );
            $clients[] = $client;

            // Contacto principal cuando hay teléfono o email.
            if (! $client->contacts()->exists() && ($primaryPhone || $primaryEmail)) {
                $contactName = $def['type'] === ClientType::PersonaFisica || $def['type'] === ClientType::Autonomo
                    ? trim(($def['name'] ?? '').' '.($def['surname'] ?? ''))
                    : 'Recepción / Secretaría';

                ClientContact::create([
                    'client_id' => $client->id,
                    'name' => $contactName !== '' ? $contactName : 'Contacto principal',
                    'role' => $def['type'] === ClientType::PersonaJuridica
                        ? 'Punto de contacto'
                        : 'Titular',
                    'email' => $primaryEmail,
                    'phone' => $primaryPhone,
                    'is_primary' => true,
                ]);
            }
        }

        return $clients;
    }

    /**
     * @param  array<string, User>  $users
     * @param  list<Client>  $clients
     * @return list<LegalCase>
     */
    private function seedCases(CaseNumberGenerator $generator, User $admin, array $users, array $clients): array
    {
        $abogado = $users['abogado'];
        $abogado2 = $users['abogado2'];

        $defs = [
            [
                'client' => $clients[0], 'responsible' => $abogado,
                'title' => 'Reclamación cantidad por daños en obra',
                'subject' => 'Demanda civil por daños y perjuicios derivados de obra defectuosa',
                'legal_area' => LegalArea::Civil, 'status' => CaseStatus::EnTramite,
                'priority' => CasePriority::Alta, 'opened_at' => '2025-09-12',
            ],
            [
                'client' => $clients[1], 'responsible' => $abogado,
                'title' => 'Despido improcedente — empresa logística',
                'subject' => 'Procedimiento por despido objetivo improcedente',
                'legal_area' => LegalArea::Laboral, 'status' => CaseStatus::VistaSenalada,
                'priority' => CasePriority::Urgente, 'opened_at' => '2026-01-20',
            ],
            [
                'client' => $clients[2], 'responsible' => $abogado2,
                'title' => 'Trámite de extranjería — arraigo social',
                'subject' => 'Solicitud de autorización de residencia por arraigo social',
                'legal_area' => LegalArea::Extranjeria, 'status' => CaseStatus::PendienteDocumentacion,
                'priority' => CasePriority::Normal, 'opened_at' => '2026-03-01',
                'confidentiality_level' => ConfidentialityLevel::Confidencial,
            ],
            [
                'client' => $clients[3], 'responsible' => $abogado2,
                'title' => 'Divorcio contencioso',
                'subject' => 'Procedimiento de divorcio contencioso con custodia compartida',
                'legal_area' => LegalArea::Familia, 'status' => CaseStatus::EnTramite,
                'priority' => CasePriority::Alta, 'opened_at' => '2025-11-04',
                'confidentiality_level' => ConfidentialityLevel::MuyConfidencial,
            ],
            [
                'client' => $clients[4], 'responsible' => $abogado,
                'title' => 'Constitución de sociedad y pactos de socios',
                'subject' => 'Asesoramiento mercantil para nueva sociedad limitada',
                'legal_area' => LegalArea::Mercantil, 'status' => CaseStatus::Cerrado,
                'priority' => CasePriority::Normal, 'opened_at' => '2025-04-15',
                'closed_at' => '2025-12-30',
            ],
            [
                'client' => $clients[5], 'responsible' => $abogado2,
                'title' => 'Reclamación contractual con proveedor',
                'subject' => 'Incumplimiento contractual y reclamación de daños',
                'legal_area' => LegalArea::Mercantil, 'status' => CaseStatus::PendienteJuzgado,
                'priority' => CasePriority::Alta, 'opened_at' => '2026-02-10',
            ],
            [
                'client' => $clients[6], 'responsible' => $admin,
                'title' => 'Reservado — asunto especialmente protegido',
                'subject' => 'Asunto interno con confidencialidad reforzada',
                'legal_area' => LegalArea::Otro, 'status' => CaseStatus::Abierto,
                'priority' => CasePriority::Urgente, 'opened_at' => '2026-04-01',
                'confidentiality_level' => ConfidentialityLevel::EspecialmenteProtegido,
            ],
            [
                'client' => $clients[7], 'responsible' => $abogado,
                'title' => 'Recurso contencioso por sanción tributaria',
                'subject' => 'Recurso ante la TEAC por sanción de la AEAT',
                'legal_area' => LegalArea::ContenciosoAdministrativo, 'status' => CaseStatus::EnRecurso,
                'priority' => CasePriority::Normal, 'opened_at' => '2025-06-22',
            ],
            [
                'client' => $clients[8], 'responsible' => $abogado2,
                'title' => 'Reclamación filtraciones cubierta comunitaria',
                'subject' => 'Reclamación civil contra contratista por filtraciones',
                'legal_area' => LegalArea::Civil, 'status' => CaseStatus::PendienteCliente,
                'priority' => CasePriority::Baja, 'opened_at' => '2025-10-08',
            ],
            [
                'client' => $clients[9], 'responsible' => $admin,
                'title' => 'Asesoramiento ordenanzas municipales',
                'subject' => 'Revisión jurídica de ordenanza municipal de tasas',
                'legal_area' => LegalArea::Administrativo, 'status' => CaseStatus::SentenciaDictada,
                'priority' => CasePriority::Normal, 'opened_at' => '2024-12-01',
            ],
            // Uno archivado para ver el badge.
            [
                'client' => $clients[0], 'responsible' => $abogado,
                'title' => 'Asesoramiento previo (archivado)',
                'subject' => 'Consulta previa sin procedimiento posterior',
                'legal_area' => LegalArea::Civil, 'status' => CaseStatus::Archivado,
                'priority' => CasePriority::Baja, 'opened_at' => '2024-03-15',
                'closed_at' => '2024-05-30',
                'archived_at' => '2024-06-15 09:00:00',
            ],
        ];

        $cases = [];
        foreach ($defs as $def) {
            /** @var Client $client */
            $client = $def['client'];
            $existing = LegalCase::where('client_id', $client->id)
                ->where('title', $def['title'])->first();
            if ($existing) {
                $cases[] = $existing;

                continue;
            }

            $case = LegalCase::create([
                'number' => $generator->next((int) (substr($def['opened_at'], 0, 4))),
                'client_id' => $client->id,
                'responsible_user_id' => $def['responsible']->id,
                'title' => $def['title'],
                'subject' => $def['subject'] ?? null,
                'legal_area' => $def['legal_area']->value,
                'status' => $def['status']->value,
                'priority' => ($def['priority'] ?? CasePriority::Normal)->value,
                'confidentiality_level' => ($def['confidentiality_level'] ?? ConfidentialityLevel::Normal)->value,
                'opened_at' => $def['opened_at'],
                'closed_at' => $def['closed_at'] ?? null,
                'archived_at' => $def['archived_at'] ?? null,
                'created_by' => $admin->id,
            ]);

            // Cliente principal como parte.
            CaseParty::create([
                'case_id' => $case->id,
                'party_type' => PartyRole::Cliente->value,
                'name' => $client->display_name,
                'client_id' => $client->id,
            ]);

            // Algunas partes adicionales para variedad.
            if (in_array($case->legal_area->value, ['civil', 'mercantil', 'laboral'], true)) {
                CaseParty::create([
                    'case_id' => $case->id,
                    'party_type' => PartyRole::Demandado->value,
                    'name' => 'Constructora Contraria S.L. (Demo)',
                    'document_type' => 'cif',
                    'document_number' => self::cif('B', 1234567),
                    'email' => 'contacto@contraria-demo.example.com',
                ]);

                CaseParty::create([
                    'case_id' => $case->id,
                    'party_type' => PartyRole::ProcuradorPropio->value,
                    'name' => 'Lucía Procuradora (Demo)',
                    'phone' => '+34 600 000 901',
                    'email' => 'procurador@example.com',
                ]);

                CaseParty::create([
                    'case_id' => $case->id,
                    'party_type' => PartyRole::LetradoContrario->value,
                    'name' => 'Letrado Contrario (Demo)',
                    'email' => 'letrado-contrario@example.com',
                ]);
            }

            $cases[] = $case;
        }

        return $cases;
    }

    /**
     * @param  list<LegalCase>  $cases
     */
    private function seedProceedings(array $cases): void
    {
        $courtsByJurisdiction = [
            'civil' => Court::where('jurisdiction', Jurisdiction::Civil->value)->limit(5)->get(),
            'penal' => Court::where('jurisdiction', Jurisdiction::Penal->value)->limit(3)->get(),
            'social' => Court::where('jurisdiction', Jurisdiction::Social->value)->limit(3)->get(),
            'mercantil' => Court::where('jurisdiction', Jurisdiction::Mercantil->value)->limit(3)->get(),
            'contencioso' => Court::where('jurisdiction', Jurisdiction::Contencioso->value)->limit(3)->get(),
        ];

        foreach ($cases as $case) {
            // Ya tiene procedimiento? skip.
            if ($case->proceedings()->exists()) {
                continue;
            }

            $juris = match ($case->legal_area->value) {
                'civil', 'familia' => 'civil',
                'penal' => 'penal',
                'laboral' => 'social',
                'mercantil' => 'mercantil',
                'contencioso_admin', 'administrativo' => 'contencioso',
                default => null,
            };

            if ($juris === null) {
                continue;
            }

            $courts = $courtsByJurisdiction[$juris] ?? collect();
            if ($courts->isEmpty()) {
                continue;
            }

            $court = $courts->random();

            Proceeding::create([
                'case_id' => $case->id,
                'court_id' => $court->id,
                'jurisdiction' => $juris,
                'procedure_type' => match ($juris) {
                    'civil' => 'Procedimiento ordinario',
                    'penal' => 'Diligencias previas',
                    'social' => 'Demanda por despido',
                    'mercantil' => 'Concurso / mercantil',
                    'contencioso' => 'Recurso contencioso-administrativo',
                    default => 'Procedimiento',
                },
                'procedure_number' => '2026/'.str_pad((string) random_int(100, 999), 4, '0', STR_PAD_LEFT),
                'autos_number' => str_pad((string) random_int(10, 99), 4, '0', STR_PAD_LEFT).'/2026',
                'phase' => match ($case->status->value) {
                    'vista_senalada' => ProceedingPhase::Juicio->value,
                    'sentencia_dictada' => ProceedingPhase::Recurso->value,
                    'en_recurso' => ProceedingPhase::Recurso->value,
                    'en_ejecucion' => ProceedingPhase::Ejecucion->value,
                    'cerrado', 'archivado' => ProceedingPhase::Archivo->value,
                    default => ProceedingPhase::Instruccion->value,
                },
                'admission_date' => $case->opened_at?->addDays(15)->toDateString(),
                'trial_date' => in_array($case->status->value, ['vista_senalada', 'sentencia_dictada', 'en_recurso'], true)
                    ? $case->opened_at?->addMonths(4)->toDateString()
                    : null,
                'judgment_date' => in_array($case->status->value, ['sentencia_dictada', 'en_recurso', 'en_ejecucion'], true)
                    ? $case->opened_at?->addMonths(6)->toDateString()
                    : null,
                'apud_acta_required' => in_array($juris, ['penal', 'social'], true),
            ]);
        }
    }

    private static function dni(int $num): string
    {
        return str_pad((string) $num, 8, '0', STR_PAD_LEFT).self::TABLA_LETRAS_DNI[$num % 23];
    }

    private static function nie(string $prefix, int $num): string
    {
        $base = match ($prefix) {
            'X' => 0, 'Y' => 1, 'Z' => 2,
            default => 0,
        };
        $padded = str_pad((string) $num, 7, '0', STR_PAD_LEFT);
        $full = (int) ((string) $base.$padded);

        return $prefix.$padded.self::TABLA_LETRAS_DNI[$full % 23];
    }

    private static function cif(string $letra, int $num): string
    {
        $padded = str_pad((string) $num, 7, '0', STR_PAD_LEFT);
        $sumOdd = 0;
        for ($i = 0; $i < 7; $i += 2) {
            $d = (int) $padded[$i] * 2;
            $sumOdd += $d > 9 ? $d - 9 : $d;
        }
        $sumEven = 0;
        for ($i = 1; $i < 7; $i += 2) {
            $sumEven += (int) $padded[$i];
        }
        $control = (10 - (($sumOdd + $sumEven) % 10)) % 10;

        $needsLetter = ['K', 'P', 'Q', 'S', 'N', 'W'];
        if (in_array($letra, $needsLetter, true)) {
            return $letra.$padded.'JABCDEFGHI'[$control];
        }

        return $letra.$padded.$control;
    }
}
