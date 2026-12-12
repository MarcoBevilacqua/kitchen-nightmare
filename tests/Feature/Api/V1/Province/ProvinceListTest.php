<?php

namespace Tests\Feature\Api\V1\Province;

use App\Models\Province;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Spec 001, AC-29: the Province list is public, sorted by name, identified by ISTAT code.
 */
class ProvinceListTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/v1/provinces';

    private function seedUnsortedProvinces(): void
    {
        Province::factory()->create(['istat_code' => '300', 'name' => 'Zara']);
        Province::factory()->create(['istat_code' => '058', 'name' => 'Roma']);
        Province::factory()->create(['istat_code' => '301', 'name' => 'Àosta']);
        Province::factory()->create(['istat_code' => '302', 'name' => 'Bari']);
        Province::factory()->create(['istat_code' => '299', 'name' => 'Bari']);
    }

    /**
     * @return list<string>
     */
    private function expectedCodes(): array
    {
        // Italian collation: accents sort with their base letter; equal names fall back to the code.
        return ['301', '299', '302', '058', '300'];
    }

    public function test_ac29_guest_and_user_get_the_list_sorted_by_name_with_codes(): void
    {
        $this->seedUnsortedProvinces();

        $guest = $this->getJson(self::URL);

        $guest->assertOk()
            ->assertJsonCount(5, 'data')
            ->assertJsonStructure(['data' => [['code', 'name']]])
            ->assertJsonPath('data.0', ['code' => '301', 'name' => 'Àosta'])
            ->assertJsonPath('data.4', ['code' => '300', 'name' => 'Zara']);
        $this->assertSame($this->expectedCodes(), array_column($guest->json('data'), 'code'));

        Sanctum::actingAs(User::factory()->withoutProvince()->create());

        $user = $this->getJson(self::URL);

        $user->assertOk();
        $this->assertSame($this->expectedCodes(), array_column($user->json('data'), 'code'));
    }

    public function test_ac29_only_code_and_name_are_exposed(): void
    {
        Province::factory()->create(['istat_code' => '058', 'name' => 'Roma']);

        $this->getJson(self::URL)
            ->assertOk()
            ->assertExactJson(['data' => [['code' => '058', 'name' => 'Roma']]]);
    }
}
