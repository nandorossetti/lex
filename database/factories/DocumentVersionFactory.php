<?php

namespace Database\Factories;

use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<DocumentVersion>
 */
class DocumentVersionFactory extends Factory
{
    protected $model = DocumentVersion::class;

    public function definition(): array
    {
        $uuid = (string) Str::uuid();
        $year = (int) now()->format('Y');

        return [
            'document_id' => Document::factory(),
            'version' => 1,
            'uploaded_by' => User::factory(),
            'storage_disk' => 'local_private',
            'storage_path' => "cases/{$year}/00000/documents/{$uuid}/v1.pdf",
            'mime_type' => 'application/pdf',
            'size_bytes' => 1024,
            'checksum' => hash('sha256', 'demo-bytes'),
            'change_note' => null,
            'created_at' => now(),
        ];
    }
}
