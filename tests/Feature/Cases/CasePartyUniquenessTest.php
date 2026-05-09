<?php

namespace Tests\Feature\Cases;

use App\Enums\UserRole;
use App\Models\CaseParty;
use App\Models\Client;
use App\Models\LegalCase;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Restricciones sobre `case_parties` (Fase 3, sec. 7.5 CLAUDE.md).
 *
 *  - Como mucho UNA parte con `party_type='cliente'` por expediente
 *    (índice único parcial en BD).
 *  - El resto de tipos (demandante, demandado, procurador_*, letrado_*,
 *    perito, testigo, otro) admite múltiples filas por expediente.
 *  - `represented_party_id` self-ref se anula (nullOnDelete) cuando se
 *    elimina la parte representada.
 */
class CasePartyUniquenessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $admin = User::factory()->create();
        $admin->assignRole(UserRole::Admin->value);
        $this->actingAs($admin);
    }

    private function makeCase(): LegalCase
    {
        return LegalCase::factory()->create([
            'client_id' => Client::factory()->create()->id,
        ]);
    }

    public function test_a_case_can_have_one_party_of_type_cliente(): void
    {
        $case = $this->makeCase();

        $party = CaseParty::create([
            'case_id' => $case->id,
            'party_type' => 'cliente',
            'name' => 'Parte cliente principal',
        ]);

        self::assertNotNull($party->id);
        self::assertSame(1, CaseParty::query()
            ->where('case_id', $case->id)
            ->where('party_type', 'cliente')
            ->count());
    }

    public function test_adding_second_party_of_type_cliente_to_same_case_fails(): void
    {
        $case = $this->makeCase();

        CaseParty::create([
            'case_id' => $case->id,
            'party_type' => 'cliente',
            'name' => 'Cliente principal',
        ]);

        // El índice único parcial debería rechazar este insert.
        $this->expectException(QueryException::class);

        CaseParty::create([
            'case_id' => $case->id,
            'party_type' => 'cliente',
            'name' => 'Otro cliente',
        ]);
    }

    public function test_other_party_types_can_have_multiple_rows_per_case(): void
    {
        $case = $this->makeCase();

        $types = [
            'demandante', 'demandado', 'denunciante', 'denunciado',
            'procurador_propio', 'procurador_contrario',
            'letrado_propio', 'letrado_contrario',
            'perito', 'testigo', 'otro',
        ];

        foreach ($types as $type) {
            CaseParty::create([
                'case_id' => $case->id,
                'party_type' => $type,
                'name' => "Primer {$type}",
            ]);
            CaseParty::create([
                'case_id' => $case->id,
                'party_type' => $type,
                'name' => "Segundo {$type}",
            ]);

            self::assertSame(
                2,
                CaseParty::query()
                    ->where('case_id', $case->id)
                    ->where('party_type', $type)
                    ->count(),
                "Debe poder haber múltiples filas de tipo [$type] por caso"
            );
        }
    }

    public function test_two_different_cases_can_each_have_their_own_cliente_party(): void
    {
        $caseA = $this->makeCase();
        $caseB = $this->makeCase();

        CaseParty::create(['case_id' => $caseA->id, 'party_type' => 'cliente', 'name' => 'A']);
        $b = CaseParty::create(['case_id' => $caseB->id, 'party_type' => 'cliente', 'name' => 'B']);

        // El unique parcial es por (case_id) WHERE party_type='cliente',
        // así que casos distintos no se pisan.
        self::assertNotNull($b->id);
    }

    public function test_represented_party_self_reference_nulls_on_parent_delete(): void
    {
        $case = $this->makeCase();

        $procurador = CaseParty::create([
            'case_id' => $case->id,
            'party_type' => 'procurador_propio',
            'name' => 'Procurador A',
        ]);

        $cliente = CaseParty::create([
            'case_id' => $case->id,
            'party_type' => 'cliente',
            'name' => 'Cliente X',
            'represented_party_id' => $procurador->id,
        ]);

        self::assertSame($procurador->id, $cliente->represented_party_id);

        $procurador->delete();

        $cliente->refresh();
        self::assertNull(
            $cliente->represented_party_id,
            'Tras borrar la parte representada, represented_party_id debe quedar NULL (nullOnDelete)'
        );
    }
}
