<?php

namespace Tests\Feature;

use App\Models\Child;
use App\Models\GrowthStandard;
use App\Models\NutritionCalculation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MeasurementAndAdminTest extends TestCase
{
    use RefreshDatabase;

    private const DATE = '2026-06-15';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed();
    }

    private function user(string $role = 'user'): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role])->save();

        return $user;
    }

    private function child(int $ageInMonths, string $method = 'standing', string $gender = 'P'): Child
    {
        $child = new Child();
        $child->forceFill([
            'user_id' => $this->user()->id,
            'name' => 'Anak Uji',
            'birth_date' => Carbon::parse(self::DATE)->subMonthsNoOverflow($ageInMonths)->subDays(3),
            'gender' => $gender,
            'weight' => 10,
            'height' => 80,
            'measurement_method' => $method,
        ])->save();

        return $child;
    }

    private function form(string $gender, string $method, array $extra = []): array
    {
        return $extra + [
            'name' => 'Bayi Uji',
            'birth_date' => '2025-06-15',
            'gender' => $gender,
            'weight' => 9,
            'height' => 74,
            'measurement_method' => $method,
        ];
    }

    public function test_parent_can_save_and_change_measurement_method(): void
    {
        $user = $this->user();

        $this->actingAs($user)->get(route('user.children.create'))->assertSee('name="measurement_method"', false);

        $this->actingAs($user)->post(route('user.children.store'), $this->form('P', 'recumbent'))->assertSessionHasNoErrors();
        $child = Child::sole();
        $this->assertSame('recumbent', $child->measurement_method);

        $this->actingAs($user)->get(route('user.children.edit', $child->id))->assertSee('value="recumbent" selected', false);

        $this->actingAs($user)->put(route('user.children.update', $child->id), $this->form('P', 'standing'))->assertSessionHasNoErrors();
        $this->assertSame('standing', $child->fresh()->measurement_method);
    }

    public function test_admin_can_save_and_change_measurement_method(): void
    {
        $admin = $this->user('admin');
        $parent = $this->user();
        $data = fn (string $method) => $this->form('P', $method, ['user_id' => $parent->id]);

        $this->actingAs($admin)->get(route('admin.children.create'))->assertSee('name="measurement_method"', false);

        $this->actingAs($admin)->post(route('admin.children.store'), $data('recumbent'))->assertSessionHasNoErrors();
        $child = Child::sole();
        $this->assertSame('recumbent', $child->measurement_method);

        $this->actingAs($admin)->get(route('admin.children.edit', $child->id))->assertSee('value="recumbent" selected', false);

        $this->actingAs($admin)->put(route('admin.children.update', $child->id), $data('standing'))->assertSessionHasNoErrors();
        $this->assertSame('standing', $child->fresh()->measurement_method);
    }

    public function test_api_accepts_measurement_method_and_keeps_it_when_omitted(): void
    {
        Sanctum::actingAs($this->user());

        $this->postJson('/api/children', $this->form('Perempuan', 'recumbent'))->assertCreated();
        $child = Child::sole();
        $this->assertSame('recumbent', $child->measurement_method);

        $data = $this->form('Perempuan', 'recumbent');
        unset($data['measurement_method']);
        $this->putJson("/api/children/{$child->id}", $data)->assertOk();
        $this->assertSame('recumbent', $child->fresh()->measurement_method);

        $this->postJson('/api/children', $this->form('Perempuan', 'jongkok'))->assertJsonValidationErrors('measurement_method');
    }

    private function adminCalculate(Child $child, float $height, float $weight): NutritionCalculation
    {
        $this->actingAs($this->user('admin'))->post(route('admin.nutrition.store'), [
            'child_id' => $child->id,
            'calculation_date' => self::DATE,
            'weight' => $weight,
            'height' => $height,
        ])->assertSessionHasNoErrors()->assertRedirect(route('admin.nutrition.index'));

        return NutritionCalculation::latest('id')->first();
    }

    private function adminResult(NutritionCalculation $calculation): array
    {
        return $this->get(route('admin.nutrition.show', $calculation->id))->assertOk()->viewData('result');
    }

    public static function parentAndAdminCases(): array
    {
        // umur (bulan), cara ukur, tinggi, berat
        return [
            'tepat 24 bulan' => [24, 'recumbent', 85.0, 11.5],
            'bayi diukur berdiri' => [12, 'standing', 73.3, 9.0],
            'balita diukur terlentang' => [40, 'recumbent', 93.6, 13.0],
        ];
    }

    #[DataProvider('parentAndAdminCases')]
    public function test_admin_and_parent_results_match(int $age, string $method, float $height, float $weight): void
    {
        $child = $this->child($age, $method);
        $child->forceFill(['height' => $height, 'weight' => $weight])->save();

        $parent = $this->actingAs($child->user)->post(route('user.nutrition.store'), [
            'child_id' => $child->id,
            'calculation_date' => self::DATE,
        ])->assertOk()->viewData('result');
        $parentRow = NutritionCalculation::latest('id')->first();

        $row = $this->adminCalculate($child, $height, $weight);
        $admin = $this->adminResult($row);

        $this->assertSame($age, $admin['ageInMonths']);
        $this->assertSame($parent['bmi'], round($admin['bmi'], 2));
        $this->assertEqualsWithDelta($parent['z_scores']['height_age'], $admin['heightZScore'], 0.001);
        $this->assertEqualsWithDelta($parent['z_scores']['weight_height'], $admin['weightHeightZScore'], 0.001);
        $this->assertSame($parent['statuses']['BB/TB'], $admin['weightHeightStatus']);

        foreach (['ideal_weight', 'height_age_months', 'energy', 'protein', 'fat', 'carbohydrate', 'energy_per_kg'] as $column) {
            $this->assertEquals($parentRow->$column, $row->$column, $column);
        }
    }

    public function test_admin_flags_values_beyond_three_standard_deviations(): void
    {
        $result = $this->adminResult($this->adminCalculate($this->child(30), 75.0, 6.0));

        $this->assertSame('Sangat pendek', $result['heightStatus']);
        $this->assertSame('Gizi buruk', $result['weightHeightStatus']);
        $this->assertSame('Berat badan sangat kurang', $result['weightStatus']);
    }

    public function test_admin_reads_gender_stored_by_the_api(): void
    {
        $result = $this->adminResult($this->adminCalculate($this->child(30, 'standing', 'Laki-laki'), 90.0, 13.0));

        $this->assertSame('male', $result['gender']);
    }

    public function test_admin_leaves_bb_tb_empty_outside_table(): void
    {
        $result = $this->adminResult($this->adminCalculate($this->child(40), 64.0, 7.0));

        $this->assertNull($result['weightHeightZScore']);
        $this->assertSame('Data standar tidak tersedia', $result['weightHeightStatus']);
    }

    public function test_admin_rejects_date_before_birth(): void
    {
        $this->actingAs($this->user('admin'))->post(route('admin.nutrition.store'), [
            'child_id' => $this->child(12)->id,
            'calculation_date' => '2020-01-01',
            'weight' => 9,
            'height' => 74,
        ])->assertSessionHasErrors('calculation_date');
    }

    public function test_admin_can_update_a_calculation(): void
    {
        $child = $this->child(30);
        $row = $this->adminCalculate($child, 90.0, 12.0);

        $this->put(route('admin.nutrition.update', $row->id), [
            'child_id' => $child->id,
            'calculation_date' => self::DATE,
            'weight' => 14,
            'height' => 95,
        ])->assertSessionHasNoErrors()->assertRedirect(route('admin.nutrition.index'));

        $median = (float) GrowthStandard::where(['gender' => 'female', 'index_type' => 'wfh', 'measurement_value' => 95])->value('median');
        $this->assertEqualsWithDelta($median, (float) $row->fresh()->ideal_weight, 0.001);
    }
}
