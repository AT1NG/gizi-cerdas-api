<?php

namespace App\Services;

use App\Models\GrowthStandard;

class AnthropometryService
{
    /**
     * Baris BB/PB (umur <= 24 bulan) atau BB/TB (> 24 bulan)
     * untuk tinggi yang dibulatkan ke 0,5 cm. Null jika di luar tabel.
     */
    public function weightForHeightStandard(string $gender, int $ageInMonths, float $height): ?GrowthStandard
    {
        return GrowthStandard::where('gender', $gender)
            ->where('index_type', $ageInMonths <= 24 ? 'wfl' : 'wfh')
            ->where('measurement_value', round($height * 2) / 2)
            ->first();
    }

    /**
     * BB ideal = median BB/PB atau BB/TB. Hanya sampai umur 60 bulan.
     */
    public function idealWeight(string $gender, int $ageInMonths, float $height): ?float
    {
        if ($ageInMonths > 60) {
            return null;
        }

        $median = $this->weightForHeightStandard($gender, $ageInMonths, $height)?->median;

        return $median === null ? null : (float) $median;
    }

    /**
     * Usia tinggi (bulan) = umur dengan median PB/U atau TB/U
     * paling dekat dengan tinggi anak. Umur 24 memakai TB/U.
     */
    public function findHeightAge(string $gender, float $height): ?int
    {
        $medians = GrowthStandard::where('gender', $gender)
            ->whereIn('index_type', ['lfa', 'hfa'])
            ->whereNotNull('median')
            ->orderBy('age_month')
            ->orderByDesc('index_type') // lfa dulu, agar hfa menimpa pada keyBy
            ->get()
            ->keyBy('age_month')
            ->map(fn (GrowthStandard $standard) => (float) $standard->median);

        if (
            !$medians->has(0) || !$medians->has(60)
            || $height < $medians[0] || $height > $medians[60]
        ) {
            return null;
        }

        return $medians
            ->map(fn (float $median) => abs($height - $median))
            ->sort()
            ->keys()
            ->first();
    }

    /**
     * Energi dan makro. Memakai BB ideal; jika tidak ada, BB aktual.
     */
    public function nutritionNeeds(string $gender, int $ageInMonths, float $weight, ?float $idealWeight): array
    {
        $energyPerKg = $this->getEnergyPerKg($ageInMonths, $gender);

        $energy = $energyPerKg === null
            ? null
            : round(($idealWeight ?? $weight) * $energyPerKg, 2);

        return [
            'energy_per_kg' => $energyPerKg,
            'energy_requirement' => $energy,
            'protein_requirement' => $energy === null ? null : round($energy * 0.15 / 4, 2),
            'fat_requirement' => $energy === null ? null : round($energy * 0.30 / 9, 2),
            'carbohydrate_requirement' => $energy === null ? null : round($energy * 0.55 / 4, 2),
        ];
    }

    public function adjustHeight(
        float $height,
        int $ageInMonths,
        string $measurementMethod
    ): float {
        $measurementMethod =
            strtolower(
                trim($measurementMethod)
            );

        /*
         * Anak 0-24 bulan:
         * standar menggunakan panjang badan
         * dalam posisi terlentang.
         */
        if ($ageInMonths <= 24) {
            if ($measurementMethod === 'standing') {
                return round(
                    $height + 0.7,
                    2
                );
            }

            return round(
                $height,
                2
            );
        }

        /*
         * Anak di atas 24 bulan:
         * standar menggunakan tinggi badan
         * dalam posisi berdiri.
         */
        if ($measurementMethod === 'recumbent') {
            return round(
                $height - 0.7,
                2
            );
        }

        return round(
            $height,
            2
        );
    }

    public function getEnergyPerKg(
        int $ageInMonths,
        string $gender
    ): ?float {
        if ($ageInMonths <= 6) {
            return 120;
        }

        if ($ageInMonths <= 12) {
            return 110;
        }

        if ($ageInMonths <= 36) {
            return 100;
        }

        if ($ageInMonths <= 72) {
            return 90;
        }

        if ($ageInMonths <= 108) {
            return 80;
        }

        if ($ageInMonths <= 144) {
            return $gender === 'male'
                ? 65
                : 55;
        }

        if ($ageInMonths <= 216) {
            return $gender === 'male'
                ? 55
                : 45;
        }

        return null;
    }

    public function calculateBmi(
        float $weight,
        float $height
    ): float {
        if ($height <= 0) {
            return 0;
        }

        $heightMeter =
            $height / 100;

        return round(
            $weight /
                ($heightMeter * $heightMeter),
            2
        );
    }

    public function normalizeGender(
        ?string $gender
    ): string {
        $gender =
            strtolower(
                trim(
                    (string) $gender
                )
            );

        if (
            in_array(
                $gender,
                [
                    'l',
                    'laki-laki',
                    'male',
                    'm',
                ],
                true
            )
        ) {
            return 'male';
        }

        return 'female';
    }

    public function calculateZScore(
        float $value,
        GrowthStandard $standard
    ): float {
        $points = [
            -3 => (float) $standard->sd_minus_3,
            -2 => (float) $standard->sd_minus_2,
            -1 => (float) $standard->sd_minus_1,
             0 => (float) $standard->median,
             1 => (float) $standard->sd_plus_1,
             2 => (float) $standard->sd_plus_2,
             3 => (float) $standard->sd_plus_3,
        ];

        /*
         * Pastikan data standar lengkap.
         */
        foreach ($points as $z => $measurement) {
            if ($measurement <= 0) {
                unset($points[$z]);
            }
        }

        if (count($points) < 2) {
            return 0;
        }

        $keys = array_keys($points);

        /*
         * Nilai berada di bawah -3 SD.
         */
        if ($value <= $points[$keys[0]]) {
            $z1 = $keys[0];
            $z2 = $keys[1];

            return round(
                $this->interpolateZScore(
                    $value,
                    $points[$z1],
                    $points[$z2],
                    $z1,
                    $z2
                ),
                2
            );
        }

        /*
         * Nilai berada di atas +3 SD.
         */
        $last = count($keys) - 1;

        if ($value >= $points[$keys[$last]]) {
            $z1 = $keys[$last - 1];
            $z2 = $keys[$last];

            return round(
                $this->interpolateZScore(
                    $value,
                    $points[$z1],
                    $points[$z2],
                    $z1,
                    $z2
                ),
                2
            );
        }

        /*
         * Cari interval SD yang sesuai.
         */
        for ($i = 0; $i < count($keys) - 1; $i++) {
            $z1 = $keys[$i];
            $z2 = $keys[$i + 1];

            $v1 = $points[$z1];
            $v2 = $points[$z2];

            if (
                $value >= $v1 &&
                $value <= $v2
            ) {
                return round(
                    $this->interpolateZScore(
                        $value,
                        $v1,
                        $v2,
                        $z1,
                        $z2
                    ),
                    2
                );
            }
        }

        return 0;
    }

    private function interpolateZScore(
        float $value,
        float $value1,
        float $value2,
        int $z1,
        int $z2
    ): float {
        if ($value2 == $value1) {
            return (float) $z1;
        }

        return $z1 +
            (
                ($value - $value1) /
                ($value2 - $value1)
            ) *
            ($z2 - $z1);
    }
}
