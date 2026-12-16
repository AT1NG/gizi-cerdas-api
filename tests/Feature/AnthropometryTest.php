<?php

namespace Tests\Feature;

use App\Models\Child;
use App\Models\GrowthStandard;
use App\Models\NutritionCalculation;
use App\Models\User;
use App\Services\AnthropometryService;
use Database\Seeders\GrowthStandardFixSeeder;
use Database\Seeders\GrowthStandardSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AnthropometryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([
            GrowthStandardSeeder::class,
            GrowthStandardFixSeeder::class,
        ]);
    }

    private function service(): AnthropometryService
    {
        return new AnthropometryService();
    }

    public static function girls(): array
    {
        // umur (bulan), tinggi (cm), usia tinggi (bulan), BB ideal (kg)
        return [
            [40, 92.9, 33, 13.4],
            [30, 80.0, 17, 10.2],
            [12, 74.0, 12, 9.0],
            [18, 70.0, 9, 8.2],
            [50, 100.0, 43, 15.2],
        ];
    }

    #[DataProvider('girls')]
    public function test_height_age_and_ideal_weight(int $age, float $height, int $heightAge, float $idealWeight): void
    {
        $this->assertSame($heightAge, $this->service()->findHeightAge('female', $height));
        $this->assertEqualsWithDelta($idealWeight, $this->service()->idealWeight('female', $age, $height), 0.001);
    }

    public function test_ideal_weight_for_newborn_length(): void
    {
        $this->assertEqualsWithDelta(3.3, $this->service()->idealWeight('female', 1, 49.5), 0.001);
    }

    public function test_ideal_weight_rounds_height_to_nearest_half_centimeter(): void
    {
        $this->assertSame(
            $this->service()->idealWeight('female', 40, 93.0),
            $this->service()->idealWeight('female', 40, 92.8)
        );
    }

    public function test_ideal_weight_is_null_outside_table_range_or_above_60_months(): void
    {
        $this->assertNull($this->service()->idealWeight('female', 12, 44.0));
        $this->assertNull($this->service()->idealWeight('female', 12, 111.0));
        $this->assertNull($this->service()->idealWeight('female', 40, 64.0));
        $this->assertNull($this->service()->idealWeight('female', 40, 121.0));
        $this->assertNull($this->service()->idealWeight('female', 61, 100.0));
    }

    public function test_height_age_is_null_outside_median_range(): void
    {
        $min = (float) GrowthStandard::where(['gender' => 'female', 'index_type' => 'lfa', 'age_month' => 0])->value('median');
        $max = (float) GrowthStandard::where(['gender' => 'female', 'index_type' => 'hfa', 'age_month' => 60])->value('median');

        $this->assertNull($this->service()->findHeightAge('female', $min - 0.1));
        $this->assertNull($this->service()->findHeightAge('female', $max + 0.1));
        $this->assertSame(0, $this->service()->findHeightAge('female', $min));
        $this->assertSame(60, $this->service()->findHeightAge('female', $max));
    }

    public function test_height_age_prefers_hfa_at_24_months(): void
    {
        // median hfa 24 perempuan = 85.7, lfa 24 = 86.4
        $this->assertSame(24, $this->service()->findHeightAge('female', 85.7));
    }

    public function test_official_24_month_values_are_seeded(): void
    {
        $expected = [
            ['hfa', 'female', [76.0, 79.3, 82.5, 85.7, 88.9, 92.2, 95.4]],
            ['hfa', 'male', [78.0, 81.0, 84.1, 87.1, 90.2, 93.2, 96.3]],
            ['lfa', 'female', [76.7, 80.0, 83.2, 86.4, 89.6, 92.9, 96.1]],
            ['lfa', 'male', [78.7, 81.7, 84.8, 87.8, 90.9, 93.9, 97.0]],
        ];
        $columns = ['sd_minus_3', 'sd_minus_2', 'sd_minus_1', 'median', 'sd_plus_1', 'sd_plus_2', 'sd_plus_3'];

        foreach ($expected as [$index, $gender, $values]) {
            $rows = GrowthStandard::where(['index_type' => $index, 'gender' => $gender, 'age_month' => 24])->get();

            $this->assertCount(1, $rows, "$index $gender");

            foreach ($columns as $i => $column) {
                $this->assertEqualsWithDelta($values[$i], (float) $rows[0]->$column, 0.001, "$index $gender $column");
            }
        }
    }

    public function test_database_seeder_includes_24_month_rows(): void
    {
        GrowthStandard::query()->delete();
        $this->seed();

        $this->assertSame(4, GrowthStandard::whereIn('index_type', ['lfa', 'hfa'])->where('age_month', 24)->count());
    }

    private function calculate(int $age, float $height, float $weight)
    {
        $this->withoutVite();

        $user = User::factory()->create();
        $user->forceFill(['role' => 'user'])->save();

        $date = Carbon::parse('2026-06-15');

        $child = new Child();
        $child->forceFill([
            'user_id' => $user->id,
            'name' => 'Anak Uji',
            'birth_date' => $date->copy()->subMonthsNoOverflow($age),
            'gender' => 'female',
            'weight' => $weight,
            'height' => $height,
            'measurement_method' => $age <= 24 ? 'recumbent' : 'standing',
        ])->save();

        return $this->actingAs($user)->post(route('user.nutrition.store'), [
            'child_id' => $child->id,
            'calculation_date' => $date->toDateString(),
        ]);
    }

    public function test_result_page_shows_bmi_in_child_info_without_anthropometry_card(): void
    {
        $response = $this->calculate(40, 92.9, 13.0);

        $response->assertOk()
            ->assertDontSee('Data Antropometri')
            ->assertSeeInOrder(['Informasi Anak', 'Tinggi Badan', 'IMT', '15,06', 'kg/m²', 'Status Gizi'], false);

        $this->assertEqualsWithDelta(13.4, (float) NutritionCalculation::sole()->ideal_weight, 0.001);
    }

    public function test_status_bb_tb_uses_wfl_at_24_months_and_tb_u_is_available(): void
    {
        $result = $this->calculate(24, 85.0, 11.5)->assertOk()->viewData('result');

        $this->assertNotNull($result['statuses']['TB/U']);
        $this->assertNotNull($result['statuses']['BB/TB']);

        $median = (float) GrowthStandard::where(['gender' => 'female', 'index_type' => 'wfl', 'measurement_value' => 85])->value('median');
        $this->assertEqualsWithDelta($median, $result['ideal_weight'], 0.001);
    }

    public function test_status_bb_tb_is_empty_when_height_is_outside_table(): void
    {
        $result = $this->calculate(40, 64.0, 7.0)->assertOk()->viewData('result');

        $this->assertNull($result['statuses']['BB/TB']);
    }

    public function test_result_page_falls_back_to_actual_weight_and_explains_missing_values(): void
    {
        $response = $this->calculate(72, 125.0, 22.0);

        $response->assertOk()
            ->assertSee('BB ideal tidak tersedia untuk tinggi/umur ini')
            ->assertSee('Usia tinggi tidak tersedia untuk tinggi ini')
            ->assertSee('BB Aktual × Kebutuhan Energi');

        $result = $response->viewData('result');
        $this->assertNull($result['ideal_weight']);
        $this->assertNull($result['height_age_months']);
        $this->assertEqualsWithDelta(22.0 * 90, $result['energy_requirement'], 0.001);
    }
}
