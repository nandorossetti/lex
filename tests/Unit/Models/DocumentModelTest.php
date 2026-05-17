<?php

namespace Tests\Unit\Models;

use App\Enums\ConfidentialityLevel;
use App\Models\Document;
use App\Models\LegalCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Cobertura de App\Models\Document: confidencialidad efectiva (blindaje por
 * caso) y scope de búsqueda full-text.
 */
class DocumentModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_effective_confidentiality_returns_own_level_when_no_case(): void
    {
        $doc = Document::factory()->create([
            'case_id' => null,
            'confidentiality_level' => ConfidentialityLevel::Confidencial->value,
        ]);

        self::assertSame(
            ConfidentialityLevel::Confidencial,
            $doc->fresh()->effectiveConfidentiality()
        );
    }

    public function test_case_confidentiality_shields_a_normal_document(): void
    {
        $case = LegalCase::factory()->create([
            'confidentiality_level' => ConfidentialityLevel::MuyConfidencial->value,
        ]);

        $doc = Document::factory()->create([
            'case_id' => $case->id,
            'confidentiality_level' => ConfidentialityLevel::Normal->value,
        ]);

        self::assertSame(
            ConfidentialityLevel::MuyConfidencial,
            $doc->fresh()->effectiveConfidentiality(),
            'El nivel del caso debe prevalecer sobre el del documento'
        );
    }

    public function test_document_level_wins_when_higher_than_case(): void
    {
        $case = LegalCase::factory()->create([
            'confidentiality_level' => ConfidentialityLevel::Normal->value,
        ]);

        $doc = Document::factory()->create([
            'case_id' => $case->id,
            'confidentiality_level' => ConfidentialityLevel::EspecialmenteProtegido->value,
        ]);

        self::assertSame(
            ConfidentialityLevel::EspecialmenteProtegido,
            $doc->fresh()->effectiveConfidentiality()
        );
    }

    public function test_search_scope_is_noop_for_empty_term(): void
    {
        Document::factory()->count(3)->create();

        self::assertSame(3, Document::query()->search('  ')->count());
        self::assertSame(3, Document::query()->search(null)->count());
    }

    public function test_search_scope_matches_title_and_ocr_text(): void
    {
        $match = Document::factory()->create([
            'title' => 'Demanda de desahucio',
            'ocr_text' => null,
        ]);
        Document::factory()->create([
            'title' => 'Escrito irrelevante',
            'ocr_text' => 'contenido sin relación',
        ]);

        $ids = Document::query()->search('desahucio')->pluck('id')->all();

        self::assertContains($match->id, $ids);
        self::assertCount(1, $ids);
    }
}
