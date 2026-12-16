<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('nutrition_calculations', function (Blueprint $table) {
            if (!Schema::hasColumn('nutrition_calculations', 'protein_requirement')) {
                $table->decimal('protein_requirement', 8, 2)->nullable();
            }

            if (!Schema::hasColumn('nutrition_calculations', 'fat_requirement')) {
                $table->decimal('fat_requirement', 8, 2)->nullable();
            }

            if (!Schema::hasColumn('nutrition_calculations', 'carbohydrate_requirement')) {
                $table->decimal('carbohydrate_requirement', 8, 2)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('nutrition_calculations', function (Blueprint $table) {
            $table->dropColumn([
                'protein_requirement',
                'fat_requirement',
                'carbohydrate_requirement',
            ]);
        });
    }
};
