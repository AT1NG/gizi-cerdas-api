<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('nutrition_calculations', function (Blueprint $table) {
            $columns = [
                'ideal_weight' => fn () => $table->decimal('ideal_weight', 8, 2)->nullable(),
                'height_age_months' => fn () => $table->unsignedInteger('height_age_months')->nullable(),
                'energy_per_kg' => fn () => $table->decimal('energy_per_kg', 8, 2)->nullable(),
                'solid_percentage' => fn () => $table->decimal('solid_percentage', 5, 2)->nullable(),
                'liquid_percentage' => fn () => $table->decimal('liquid_percentage', 5, 2)->nullable(),
                'solid_energy' => fn () => $table->decimal('solid_energy', 8, 2)->nullable(),
                'liquid_energy' => fn () => $table->decimal('liquid_energy', 8, 2)->nullable(),
                'liquid_ml' => fn () => $table->decimal('liquid_ml', 8, 2)->nullable(),
                'food_quantitative' => fn () => $table->json('food_quantitative')->nullable(),
            ];

            foreach ($columns as $column => $callback) {
                if (!Schema::hasColumn('nutrition_calculations', $column)) {
                    $callback();
                }
            }
        });
    }

    public function down(): void
    {
        // Kolom dipertahankan agar data tidak hilang saat rollback.
    }
};
