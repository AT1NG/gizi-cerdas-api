<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('nutrition_calculations', 'energy_requirement')) {
            return;
        }

        Schema::table('nutrition_calculations', function (Blueprint $table) {
            $table->decimal('energy_requirement', 8, 2)->nullable()->after('energy_per_kg');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('nutrition_calculations', 'energy_requirement')) {
            Schema::table('nutrition_calculations', function (Blueprint $table) {
                $table->dropColumn('energy_requirement');
            });
        }
    }
};
