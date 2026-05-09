<?php

namespace Database\Factories;

use App\Enums\ConfidentialityLevel;
use App\Enums\DocumentStatus;
use App\Enums\DocumentTypeEnum;
use App\Enums\OcrStatus;
use App\Models\Document;
use App\Models\LegalCase;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Datos sintéticos para `Document`. Solo metadata: el binario lo gestionan
 * los tests creando un fichero a mano cuando hace falta.
 *
 * @extends Factory<Document>
 */
class DocumentFactory extends Factory
{
    protected $model = Document::class;

    public function definition(): array
    {
        $uuid = (string) Str::uuid();
        $year = (int) now()->format('Y');
        $caseId = '00000';

        return [
            'case_id' => LegalCase::factory(),
            'client_id' => null,
            'uploaded_by' => User::factory(),
            'title' => fake()->sentence(3),
            'original_filename' => 'demo.pdf',
            'storage_disk' => 'local_private',
            'storage_path' => "cases/{$year}/{$caseId}/documents/{$uuid}/v1.pdf",
            'mime_type' => 'application/pdf',
            'size_bytes' => 1024,
            'checksum' => hash('sha256', 'demo-bytes'),
            'document_type' => DocumentTypeEnum::DocumentacionInicial->value,
            'status' => DocumentStatus::Final->value,
            'confidentiality_level' => ConfidentialityLevel::Normal->value,
            'document_date' => null,
            'ocr_status' => OcrStatus::Skipped->value,
            'ocr_text' => null,
            'current_version' => 1,
            'metadata' => null,
        ];
    }
}
