<?php

namespace Tests\Feature\Clients;

use App\Enums\ClientDocumentType;
use App\Enums\ClientType;
use App\Enums\UserRole;
use App\Models\Client;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class DuplicateCheckResponseSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function actingAsAbogado(): User
    {
        $user = User::factory()->create();
        $user->assignRole(UserRole::Abogado->value);
        $this->actingAs($user);

        return $user;
    }

    public function test_response_does_not_expose_document_number_or_document_type_in_exact_or_similar(): void
    {
        $this->actingAsAbogado();

        $existing = Client::factory()->create([
            'type' => ClientType::PersonaFisica->value,
            'document_type' => ClientDocumentType::Dni->value,
            'document_number' => '12345678Z',
            'name' => 'Marta',
            'surname' => 'García',
        ]);

        $response = $this->postJson(route('clients.duplicate-check'), [
            'document_type' => 'dni',
            'document_number' => '12345678Z',
        ]);

        $response->assertOk();

        // No PII document fields ever leave the API.
        $response->assertJsonMissingPath('exact.document_number');
        $response->assertJsonMissingPath('exact.document_type');

        $similar = $response->json('similar') ?? [];
        foreach ($similar as $row) {
            self::assertArrayNotHasKey('document_number', $row, 'similar entry must not include document_number');
            self::assertArrayNotHasKey('document_type', $row, 'similar entry must not include document_type');
        }

        // The legitimate use of the endpoint still works:
        $response->assertJsonPath('exact.id', $existing->id);
        $response->assertJsonPath('exact.display_name', $existing->display_name);
    }

    public function test_endpoint_is_rate_limited_at_30_requests_per_minute(): void
    {
        $this->actingAsAbogado();

        $payload = [
            'document_type' => 'dni',
            'document_number' => '00000000T',
        ];

        for ($i = 0; $i < 30; $i++) {
            $this->postJson(route('clients.duplicate-check'), $payload)->assertOk();
        }

        $this->postJson(route('clients.duplicate-check'), $payload)->assertStatus(429);
    }
}
