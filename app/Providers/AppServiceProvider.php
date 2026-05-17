<?php

namespace App\Providers;

use App\Enums\UserRole;
use App\Events\ProceedingTrialDateChanged;
use App\Listeners\CreateOrUpdateTrialEvent;
use App\Listeners\RecordFailedLogin;
use App\Listeners\RecordLoginAudit;
use App\Listeners\RecordLogoutAudit;
use App\Models\CaseParty;
use App\Models\Communication;
use App\Models\Court;
use App\Models\Document;
use App\Models\EmailAccount;
use App\Models\EmailMessage;
use App\Models\Event as CalendarEvent;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\LegalCase;
use App\Models\LexnetNotification;
use App\Models\Payment;
use App\Models\Proceeding;
use App\Models\Provision;
use App\Models\Task;
use App\Models\User;
use App\Policies\CasePartyPolicy;
use App\Policies\CasePolicy;
use App\Policies\CommunicationPolicy;
use App\Policies\CourtPolicy;
use App\Policies\DocumentPolicy;
use App\Policies\EmailAccountPolicy;
use App\Policies\EmailMessagePolicy;
use App\Policies\EventPolicy;
use App\Policies\ExpensePolicy;
use App\Policies\InvoicePolicy;
use App\Policies\LexnetNotificationPolicy;
use App\Policies\PaymentPolicy;
use App\Policies\ProceedingPolicy;
use App\Policies\ProvisionPolicy;
use App\Policies\TaskPolicy;
use App\Services\Documents\ClaudeDocumentAnalyzer;
use App\Services\Documents\DocumentAnalysisServiceInterface;
use App\Services\Documents\LocalPrivateStorage;
use App\Services\Documents\NullDocumentAnalyzer;
use App\Services\Documents\StorageServiceInterface;
use App\Services\Email\MailboxClientInterface;
use App\Services\Email\WebklexImapClient;
use App\Services\Search\PostgresFullTextSearch;
use App\Services\Search\SearchServiceInterface;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Storage documental (Fase 4 / ADR-0006). Adaptador único por ahora;
        // si en Fase 10 añadimos S3, se sustituye aquí.
        $this->app->bind(StorageServiceInterface::class, LocalPrivateStorage::class);

        // Adaptador de análisis documental: Claude o Null según config.
        // Default conservador: Null (no consume créditos en local/CI).
        $this->app->bind(DocumentAnalysisServiceInterface::class, function ($app) {
            return match ((string) config('lex.documents.analyzer', 'null')) {
                'claude' => $app->make(ClaudeDocumentAnalyzer::class),
                default => $app->make(NullDocumentAnalyzer::class),
            };
        });

        // Buscador global (Fase 8). Adaptador único por ahora; si en el
        // futuro se introduce Meilisearch/Typesense, se sustituye aquí.
        $this->app->bind(SearchServiceInterface::class, PostgresFullTextSearch::class);

        // Cliente IMAP (ADR-0018). Inyectable para tests.
        $this->app->bind(MailboxClientInterface::class, WebklexImapClient::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->registerAuditListeners();
        $this->registerAuthorization();
    }

    protected function registerAuditListeners(): void
    {
        Event::listen(Login::class, RecordLoginAudit::class);
        Event::listen(Logout::class, RecordLogoutAudit::class);
        Event::listen(Failed::class, RecordFailedLogin::class);

        // Fase 6 — agenda: cuando cambia trial_date en un procedimiento se
        // crea o actualiza el evento juicio en la agenda del caso (con
        // sincronización de recordatorios).
        Event::listen(ProceedingTrialDateChanged::class, CreateOrUpdateTrialEvent::class);
    }

    protected function registerAuthorization(): void
    {
        Gate::before(fn (User $user) => $user->hasRole(UserRole::Admin->value) ? true : null);

        Gate::define('manageUsers', fn (User $user) => $user->hasRole(UserRole::Admin->value));

        Gate::define('viewAudit', fn (User $user) => $user->hasAnyRole([
            UserRole::Admin->value,
            UserRole::Direccion->value,
        ]));

        // Las policies de Fase 3 se registran a mano porque el nombre del modelo
        // (LegalCase) no coincide con el del policy (CasePolicy) por convención
        // semántica del dominio.
        Gate::policy(LegalCase::class, CasePolicy::class);
        Gate::policy(Court::class, CourtPolicy::class);
        Gate::policy(CaseParty::class, CasePartyPolicy::class);
        Gate::policy(Proceeding::class, ProceedingPolicy::class);
        Gate::policy(Document::class, DocumentPolicy::class);
        Gate::policy(Communication::class, CommunicationPolicy::class);
        Gate::policy(CalendarEvent::class, EventPolicy::class);
        Gate::policy(Task::class, TaskPolicy::class);
        Gate::policy(Provision::class, ProvisionPolicy::class);
        Gate::policy(Payment::class, PaymentPolicy::class);
        Gate::policy(Expense::class, ExpensePolicy::class);
        Gate::policy(Invoice::class, InvoicePolicy::class);
        Gate::policy(LexnetNotification::class, LexnetNotificationPolicy::class);
        Gate::policy(EmailAccount::class, EmailAccountPolicy::class);
        Gate::policy(EmailMessage::class, EmailMessagePolicy::class);
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
