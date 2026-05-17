<?php

namespace Tests\Unit\Policies;

use App\Enums\ConfidentialityLevel;
use App\Enums\DocumentTypeEnum;
use App\Enums\UserRole;
use App\Models\Document;
use App\Models\LegalCase;
use App\Models\User;
use App\Policies\DocumentPolicy;

class DocumentPolicyTest extends PolicyTestCase
{
    private DocumentPolicy $policy;

    protected function setUp(): void
    {
        parent::setUp();
        $this->policy = new DocumentPolicy;
    }

    public function test_view_requires_documents_view_permission(): void
    {
        $colaborador = $this->userWithRole(UserRole::ColaboradorExterno->value);
        $case = LegalCase::factory()->create(['responsible_user_id' => $colaborador->id]);
        $doc = Document::factory()->create([
            'case_id' => $case->id,
            'confidentiality_level' => ConfidentialityLevel::Normal->value,
        ]);

        self::assertTrue($this->policy->view($colaborador, $doc));

        // Sin documents.view no se puede (rol inexistente => quitamos permisos
        // usando un rol sin ese permiso: ninguno carece de documents.view salvo
        // que no tenga rol; probamos un usuario sin rol).
        $noRole = User::factory()->create();
        self::assertFalse($this->policy->view($noRole, $doc));
    }

    public function test_view_delegates_case_access_for_scoped_roles(): void
    {
        $abogado = $this->userWithRole(UserRole::Abogado->value);
        $foreignCase = LegalCase::factory()->create(['responsible_user_id' => null]);
        $doc = Document::factory()->create(['case_id' => $foreignCase->id]);

        self::assertFalse($this->policy->view($abogado, $doc), 'abogado no responsable no ve');

        $ownCase = LegalCase::factory()->create(['responsible_user_id' => $abogado->id]);
        $ownDoc = Document::factory()->create(['case_id' => $ownCase->id]);
        self::assertTrue($this->policy->view($abogado, $ownDoc));
    }

    public function test_orphan_document_without_case_is_evaluated_without_case_scope(): void
    {
        $admin_like = $this->userWithRole(UserRole::Administrativo->value);
        $doc = Document::factory()->create([
            'case_id' => null,
            'confidentiality_level' => ConfidentialityLevel::Normal->value,
        ]);

        self::assertTrue($this->policy->view($admin_like, $doc));
    }

    public function test_sensitive_document_requires_cases_viewsensitive(): void
    {
        $administrativo = $this->userWithRole(UserRole::Administrativo->value);
        $direccion = $this->userWithRole(UserRole::Direccion->value);

        $case = LegalCase::factory()->create([
            'confidentiality_level' => ConfidentialityLevel::MuyConfidencial->value,
        ]);
        $doc = Document::factory()->create([
            'case_id' => $case->id,
            'confidentiality_level' => ConfidentialityLevel::Normal->value,
        ]);

        // administrativo no tiene cases.viewSensitive y además el caso
        // muy_confidencial bloquea su CasePolicy::view.
        self::assertFalse($this->policy->view($administrativo, $doc));
        // direccion sí tiene cases.viewSensitive.
        self::assertTrue($this->policy->view($direccion, $doc));
    }

    public function test_accounting_scope_limits_to_financial_documents(): void
    {
        $contabilidad = $this->userWithRole(UserRole::Contabilidad->value);

        $case = LegalCase::factory()->create();
        $invoiceDoc = Document::factory()->create([
            'case_id' => $case->id,
            'document_type' => DocumentTypeEnum::Factura->value,
            'confidentiality_level' => ConfidentialityLevel::Normal->value,
        ]);
        $otherDoc = Document::factory()->create([
            'case_id' => $case->id,
            'document_type' => DocumentTypeEnum::DocumentacionInicial->value,
            'confidentiality_level' => ConfidentialityLevel::Normal->value,
        ]);

        self::assertTrue($this->policy->view($contabilidad, $invoiceDoc));
        self::assertFalse($this->policy->view($contabilidad, $otherDoc));
        self::assertTrue($this->policy->download($contabilidad, $invoiceDoc));
        self::assertFalse($this->policy->download($contabilidad, $otherDoc));
    }

    public function test_download_requires_download_and_view_permissions(): void
    {
        $soloLectura = $this->userWithRole(UserRole::SoloLectura->value);
        $abogado = $this->userWithRole(UserRole::Abogado->value);

        $case = LegalCase::factory()->create(['responsible_user_id' => $abogado->id]);
        $doc = Document::factory()->create(['case_id' => $case->id]);

        // solo_lectura tiene documents.view pero NO documents.download.
        self::assertFalse($this->policy->download($soloLectura, $doc));
        self::assertTrue($this->policy->download($abogado, $doc));
    }

    public function test_create_requires_upload_and_case_view(): void
    {
        $abogado = $this->userWithRole(UserRole::Abogado->value);
        $ownCase = LegalCase::factory()->create(['responsible_user_id' => $abogado->id]);
        $foreignCase = LegalCase::factory()->create(['responsible_user_id' => null]);

        self::assertTrue($this->policy->create($abogado, $ownCase));
        self::assertFalse($this->policy->create($abogado, $foreignCase));

        $soloLectura = $this->userWithRole(UserRole::SoloLectura->value);
        self::assertFalse($this->policy->create($soloLectura, $ownCase));
    }

    public function test_update_mirrors_view_chain(): void
    {
        $abogado = $this->userWithRole(UserRole::Abogado->value);
        $ownCase = LegalCase::factory()->create(['responsible_user_id' => $abogado->id]);
        $doc = Document::factory()->create(['case_id' => $ownCase->id]);

        self::assertTrue($this->policy->update($abogado, $doc));

        $soloLectura = $this->userWithRole(UserRole::SoloLectura->value);
        self::assertFalse($this->policy->update($soloLectura, $doc));
    }

    public function test_delete_only_admin_or_direccion(): void
    {
        $doc = Document::factory()->create();

        self::assertTrue($this->policy->delete($this->userWithRole(UserRole::Direccion->value), $doc));
        self::assertFalse($this->policy->delete($this->userWithRole(UserRole::Abogado->value), $doc));
        self::assertFalse($this->policy->delete($this->userWithRole(UserRole::Contabilidad->value), $doc));
    }
}
