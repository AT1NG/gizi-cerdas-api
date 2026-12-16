<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Menambahkan kolom dasar yang belum tersedia.
     * Tabel sudah dibuat oleh migration sebelumnya.
     */
    public function up(): void
    {
        Schema::table('nutrition_calculations', function (Blueprint $table) {
            if (!Schema::hasColumn('nutrition_calculations', 'calculation_date')) {
                $table->date('calculation_date')->nullable();
            }

            if (!Schema::hasColumn('nutrition_calculations', 'age_in_months')) {
                $table->integer('age_in_months')->nullable();
            }

            if (!Schema::hasColumn('nutrition_calculations', 'bmi')) {
                $table->decimal('bmi', 6, 2)->nullable();
            }

            if (!Schema::hasColumn('nutrition_calculations', 'nutrition_status')) {
                $table->string('nutrition_status')->nullable();
            }

            if (!Schema::hasColumn('nutrition_calculations', 'recommendation')) {
                $table->text('recommendation')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('nutrition_calculations', function (Blueprint $table) {
            $table->dropColumn([
                'calculation_date',
                'age_in_months',
                'bmi',
                'nutrition_status',
                'recommendation',
            ]);
        });
    }
};
