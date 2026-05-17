<?php

namespace Tests\Unit\Models;

use App\Enums\ClientType;
use App\Enums\PaymentMethod;
use App\Enums\ReminderStatus;
use App\Models\Client;
use App\Models\ClientContact;
use App\Models\Document;
use App\Models\EmailAccount;
use App\Models\EmailAttachment;
use App\Models\EmailMessage;
use App\Models\Event;
use App\Models\Expense;
use App\Models\Import;
use App\Models\ImportRow;
use App\Models\Invoice;
use App\Models\LegalCase;
use App\Models\Payment;
use App\Models\Reminder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Cobertura de accessors/casts/scopes/relaciones poco testeados:
 * Client (getDisplayName, scopeSearch, scopeWhereDocument), Payment, Expense,
 * Reminder (morph + scopes implícitos), EmailAccount (encrypted + hidden),
 * EmailAttachment, ImportRow.
 */
class ModelAccessorsAndCastsTest extends TestCase
{
    use RefreshDatabase;

    // ---------------- Client ----------------

    public function test_client_display_name_for_individual(): void
    {
        $client = Client::factory()->personaFisica()->create([
            'name' => 'María',
            'surname' => 'Pérez Ruiz',
        ]);

        self::assertSame('María Pérez Ruiz', $client->display_name);
    }

    public function test_client_display_name_for_legal_entity_uses_business_name(): void
    {
        $client = Client::factory()->personaJuridica()->create([
            'business_name' => 'Acme Legal SL',
        ]);

        self::assertSame('Acme Legal SL', $client->display_name);
    }

    public function test_client_display_name_fallbacks_to_document_number(): void
    {
        $client = Client::factory()->create([
            'type' => ClientType::Otro->value,
            'name' => null,
            'surname' => null,
            'business_name' => null,
            'document_number' => 'X9999999Z',
        ]);

        self::assertSame('X9999999Z', $client->display_name);
    }

    public function test_client_search_scope_noop_and_match(): void
    {
        $target = Client::factory()->create(['surname' => 'Buscable Único']);
        Client::factory()->create(['surname' => 'Otro Apellido']);

        self::assertSame(2, Client::query()->search('')->count());
        self::assertSame(2, Client::query()->search(null)->count());

        $ids = Client::query()->search('Buscable')->pluck('id')->all();
        self::assertContains($target->id, $ids);
    }

    public function test_client_search_scope_matches_contact_email(): void
    {
        $client = Client::factory()->create();
        ClientContact::query()->create([
            'client_id' => $client->id,
            'name' => 'Contacto',
            'email' => 'unico-buscable@example.com',
        ]);

        $ids = Client::query()->search('unico-buscable@example.com')->pluck('id')->all();
        self::assertContains($client->id, $ids);
    }

    public function test_client_where_document_scope(): void
    {
        $client = Client::factory()->withDocument('dni', '99000099A')->create();

        $found = Client::query()->whereDocument('DNI', ' 99000099a ')->first();
        self::assertNotNull($found);
        self::assertSame($client->id, $found->id);

        // Sin tipo o número → 1=0 (no resultados).
        self::assertSame(0, Client::query()->whereDocument(null, null)->count());
        self::assertSame(0, Client::query()->whereDocument('dni', '')->count());
    }

    // ---------------- Payment ----------------

    public function test_payment_casts_and_relations(): void
    {
        $user = User::factory()->create();
        $invoice = Invoice::factory()->create();
        $doc = Document::factory()->create();
        $case = LegalCase::factory()->create();

        $payment = Payment::factory()->create([
            'case_id' => $case->id,
            'amount' => 1234.5,
            'payment_method' => PaymentMethod::Transferencia->value,
            'invoice_id' => $invoice->id,
            'document_id' => $doc->id,
            'received_by' => $user->id,
            'created_by' => $user->id,
        ]);
        $payment = $payment->fresh();

        self::assertSame('1234.50', $payment->amount);
        self::assertInstanceOf(PaymentMethod::class, $payment->payment_method);
        self::assertTrue($payment->case->is($case));
        self::assertTrue($payment->invoice->is($invoice));
        self::assertTrue($payment->document->is($doc));
        self::assertTrue($payment->receiver->is($user));
        self::assertTrue($payment->creator->is($user));
        self::assertTrue($payment->client !== null);
    }

    public function test_payment_soft_deletes(): void
    {
        $payment = Payment::factory()->create();
        $payment->delete();

        self::assertSoftDeleted($payment);
    }

    // ---------------- Expense ----------------

    public function test_expense_casts_and_relations(): void
    {
        $user = User::factory()->create();
        $doc = Document::factory()->create();
        $case = LegalCase::factory()->create();

        $expense = Expense::factory()->create([
            'case_id' => $case->id,
            'amount' => 99.9,
            'document_id' => $doc->id,
            'created_by' => $user->id,
        ]);
        $expense = $expense->fresh();

        self::assertSame('99.90', $expense->amount);
        self::assertNotNull($expense->expense_date);
        self::assertTrue($expense->case->is($case));
        self::assertTrue($expense->document->is($doc));
        self::assertTrue($expense->creator->is($user));

        $expense->delete();
        self::assertSoftDeleted($expense);
    }

    // ---------------- Reminder ----------------

    public function test_reminder_morph_user_and_casts(): void
    {
        $event = Event::factory()->create();
        $user = User::factory()->create();

        $reminder = Reminder::factory()->create([
            'remindable_type' => Event::class,
            'remindable_id' => $event->id,
            'user_id' => $user->id,
            'payload' => ['offset_days' => 7],
            'status' => ReminderStatus::Pending->value,
        ]);
        $reminder = $reminder->fresh();

        self::assertInstanceOf(ReminderStatus::class, $reminder->status);
        self::assertIsArray($reminder->payload);
        self::assertSame(7, $reminder->payload['offset_days']);
        self::assertTrue($reminder->remindable->is($event));
        self::assertTrue($reminder->user->is($user));
    }

    // ---------------- EmailAccount ----------------

    public function test_email_account_encrypts_password_and_hides_it(): void
    {
        $user = User::factory()->create();
        $account = EmailAccount::factory()->create(['user_id' => $user->id]);

        $account->setImapPassword('s3cr3t-imap');
        $account->save();

        // El valor en BD NO es el texto plano.
        $raw = DB::table('email_accounts')->where('id', $account->id)->value('imap_password_encrypted');
        self::assertNotSame('s3cr3t-imap', $raw);

        self::assertSame('s3cr3t-imap', $account->fresh()->readDecryptedImapPassword());

        // Oculto en serialización.
        self::assertArrayNotHasKey('imap_password_encrypted', $account->fresh()->toArray());

        self::assertTrue($account->user->is($user));
        self::assertTrue($account->messages()->count() === 0);
    }

    // ---------------- EmailAttachment ----------------

    public function test_email_attachment_casts_and_relations(): void
    {
        $message = EmailMessage::factory()->create();
        $doc = Document::factory()->create();

        $attachment = EmailAttachment::query()->create([
            'email_message_id' => $message->id,
            'filename' => 'adjunto.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => '4096',
            'is_inline' => 1,
            'document_id' => $doc->id,
        ]);
        $attachment = $attachment->fresh();

        self::assertSame(4096, $attachment->size_bytes);
        self::assertIsInt($attachment->size_bytes);
        self::assertTrue($attachment->is_inline);
        self::assertTrue($attachment->message->is($message));
        self::assertTrue($attachment->document->is($doc));
    }

    // ---------------- ImportRow ----------------

    public function test_import_row_casts_and_relation(): void
    {
        $import = Import::query()->create([
            'type' => 'clients',
            'filename' => 'c.csv',
            'storage_path' => 'imports/c.csv',
            'status' => 'pending',
            'uploaded_by' => User::factory()->create()->id,
            'total_rows' => 1,
            'valid_rows' => 0,
            'error_rows' => 0,
        ]);

        $row = ImportRow::query()->create([
            'import_id' => $import->id,
            'row_number' => 1,
            'status' => 'invalid',
            'raw_data' => ['col' => 'val'],
            'normalized_data' => ['name' => 'Norm'],
            'errors' => ['document_number' => 'duplicado'],
        ]);
        $row = $row->fresh();

        self::assertIsArray($row->raw_data);
        self::assertIsArray($row->normalized_data);
        self::assertIsArray($row->errors);
        self::assertSame('val', $row->raw_data['col']);
        self::assertTrue($row->import->is($import));
    }
}
