<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class GrowthStandardFixSeeder extends Seeder
{
    /**
     * Data umur 24 bulan: seeder utama hanya berisi PB/U (lfa)
     * sampai 23 bulan dan TB/U (hfa) mulai 25 bulan.
     *
     * TODO: cek ulang angka ke tabel PMK No. 2 Tahun 2020.
     */
    public function run(): void
    {
        // Urutan nilai: -3SD, -2SD, -1SD, median, +1SD, +2SD, +3SD
        $rows = [
            ['hfa', 'female', [76.0, 79.3, 82.5, 85.7, 88.9, 92.2, 95.4]],
            ['hfa', 'male', [78.0, 81.0, 84.1, 87.1, 90.2, 93.2, 96.3]],
            ['lfa', 'female', [76.7, 80.0, 83.2, 86.4, 89.6, 92.9, 96.1]],
            ['lfa', 'male', [78.7, 81.7, 84.8, 87.8, 90.9, 93.9, 97.0]],
        ];

        $columns = [
            'sd_minus_3', 'sd_minus_2', 'sd_minus_1', 'median',
            'sd_plus_1', 'sd_plus_2', 'sd_plus_3',
        ];

        foreach ($rows as [$indexType, $gender, $values]) {
            DB::table('growth_standards')->updateOrInsert(
                [
                    'gender' => $gender,
                    'index_type' => $indexType,
                    'age_month' => 24,
                ],
                [
                    'measurement_value' => null,
                    'measurement_unit' => 'month',
                    ...array_combine($columns, $values),
                ]
            );
        }
    }
}
