<?php

namespace Tests\Unit\Models;

use App\Enums\LexnetFileKind;
use App\Enums\PartyRole;
use App\Enums\PaymentMethod;
use App\Enums\ProvisionStatus;
use App\Models\CaseParty;
use App\Models\Client;
use App\Models\Document;
use App\Models\Import;
use App\Models\ImportRow;
use App\Models\LegalCase;
use App\Models\LexnetNotification;
use App\Models\LexnetNotificationFile;
use App\Models\Provision;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Cobertura de casts y relaciones no triviales de modelos con baja cobertura:
 * CaseParty, Provision, Import, LexnetNotificationFile.
 */
class RelationalModelsTest extends TestCase
{
    use RefreshDatabase;

    // ---------------- CaseParty ----------------

    public function test_case_party_casts_and_relations(): void
    {
        $case = LegalCase::factory()->create();
        $client = Client::factory()->create();

        $represented = CaseParty::query()->create([
            'case_id' => $case->id,
            'party_type' => PartyRole::Cliente->value,
            'name' => 'Cliente Demo',
            'client_id' => $client->id,
        ]);

        $procurador = CaseParty::query()->create([
            'case_id' => $case->id,
            'party_type' => PartyRole::ProcuradorPropio->value,
            'name' => 'Procurador Demo',
            'represented_party_id' => $represented->id,
        ]);

        self::assertInstanceOf(PartyRole::class, $procurador->party_type);
        self::assertSame(PartyRole::ProcuradorPropio, $procurador->party_type);

        self::assertTrue($procurador->legalCase->is($case));
        self::assertTrue($represented->client->is($client));
        self::assertTrue($procurador->represented->is($represented));
        self::assertTrue($represented->representatives->contains($procurador));
    }

    public function test_case_party_legal_case_relation_can_load_trashed(): void
    {
        $case = LegalCase::factory()->create();
        $party = CaseParty::query()->create([
            'case_id' => $case->id,
            'party_type' => PartyRole::Demandado->value,
            'name' => 'Contrario',
        ]);

        $case->delete();

        $reloaded = $party->legalCase()->withTrashed()->first();
        self::assertNotNull($reloaded);
        self::assertTrue($reloaded->trashed());
    }

    // ---------------- Provision ----------------

    public function test_provision_casts_money_dates_and_enums(): void
    {
        $case = LegalCase::factory()->create();
        $provision = Provision::factory()->create([
            'case_id' => $case->id,
            'requested_amount' => 1500,
            'received_amount' => 750.5,
            'status' => ProvisionStatus::ParcialmenteRecibida->value,
            'payment_method' => PaymentMethod::Transferencia->value,
        ]);

        $provision = $provision->fresh();

        self::assertSame('1500.00', $provision->requested_amount);
        self::assertSame('750.50', $provision->received_amount);
        self::assertInstanceOf(ProvisionStatus::class, $provision->status);
        self::assertInstanceOf(PaymentMethod::class, $provision->payment_method);
        self::assertTrue($provision->case->is($case));
    }

    public function test_provision_creator_and_document_relations(): void
    {
        $user = User::factory()->create();
        $doc = Document::factory()->create();
        $provision = Provision::factory()->create([
            'created_by' => $user->id,
            'document_id' => $doc->id,
        ]);

        self::assertTrue($provision->creator->is($user));
        self::assertTrue($provision->document->is($doc));
    }

    // ---------------- Import ----------------

    public function test_import_metadata_cast_and_relations(): void
    {
        $user = User::factory()->create();
        $import = Import::query()->create([
            'type' => 'clients',
            'filename' => 'clientes.csv',
            'storage_path' => 'imports/clientes.csv',
            'status' => 'pending',
            'uploaded_by' => $user->id,
            'total_rows' => 2,
            'valid_rows' => 0,
            'error_rows' => 0,
            'metadata' => ['delimiter' => ';'],
        ]);

        ImportRow::query()->create([
            'import_id' => $import->id,
            'row_number' => 1,
            'status' => 'pending',
            'raw_data' => ['a' => 'b'],
        ]);

        $import = $import->fresh();

        self::assertIsArray($import->metadata);
        self::assertSame(';', $import->metadata['delimiter']);
        self::assertTrue($import->uploader->is($user));
        self::assertCount(1, $import->rows);
        self::assertTrue($import->trashed() === false);
    }

    public function test_import_soft_deletes(): void
    {
        $import = Import::query()->create([
            'type' => 'cases',
            'filename' => 'x.csv',
            'storage_path' => 'imports/x.csv',
            'status' => 'pending',
            'uploaded_by' => User::factory()->create()->id,
            'total_rows' => 0,
            'valid_rows' => 0,
            'error_rows' => 0,
        ]);

        $import->delete();

        self::assertSoftDeleted($import);
        self::assertNotNull(Import::withTrashed()->find($import->id));
    }

    // ---------------- LexnetNotificationFile ----------------

    public function test_lexnet_notification_file_casts_and_relations(): void
    {
        $notification = LexnetNotification::factory()->create();
        $doc = Document::factory()->create();

        $file = LexnetNotificationFile::query()->create([
            'lexnet_notification_id' => $notification->id,
            'kind' => LexnetFileKind::Escrito->value,
            'original_filename' => 'escrito.pdf',
            'storage_disk' => 'local_private',
            'storage_path' => 'lexnet/escrito.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => '2048',
            'checksum' => hash('sha256', 'x'),
            'metadata' => ['page_count' => 3],
            'document_id' => $doc->id,
        ]);

        $file = $file->fresh();

        self::assertInstanceOf(LexnetFileKind::class, $file->kind);
        self::assertSame(2048, $file->size_bytes);
        self::assertIsInt($file->size_bytes);
        self::assertIsArray($file->metadata);
        self::assertSame(3, $file->metadata['page_count']);
        self::assertTrue($file->notification->is($notification));
        self::assertTrue($file->document->is($doc));
    }
}
