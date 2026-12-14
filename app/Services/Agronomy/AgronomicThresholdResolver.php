<?php

namespace App\Services\Agronomy;

use App\Models\CropType;
use App\Models\Media;
use App\Models\SchoolSetting;

class AgronomicThresholdResolver
{
    /**
     * Vocational precision agriculture standard thresholds (SMK ATPH 4.0).
     */
    public const DEFAULTS = [
        'ph' => [
            'parameter' => 'pH Tanah',
            'key' => 'ph',
            'ideal_min' => 6.0,
            'ideal_max' => 7.2,
            'unit' => 'pH',
            'step' => 0.1,
            'scale_min' => 0,
            'scale_max' => 14,
            'critical_low' => 5.5,
            'critical_high' => 8.0,
            'sublabel' => 'Aktivitas ion H⁺',
            'definition' => 'Kemasaman tanah penentu daya larut hara perakaran.',
            'importance' => 'Mengatur kelarutan nutrisi makro-mikro tanaman.',
            'riskNote' => 'pH ekstrem (< 5,5 atau > 7,5) mengikat hara dan merusak akar.',
            'low_implication' => 'Kemasaman tinggi (fiksasi fosfor, kelarutan logam meningkat)',
            'high_implication' => 'Kondisi basa (ketersediaan unsur mikro menurun)',
            'source_title' => 'Preset Acuan Aplikasi (Praktikum ATPH)',
            'crop_applicability' => 'Tanaman Hortikultura (Solanaceae / Tomat Ceri, Cabai)',
            'growing_medium' => 'Substrat Tanah / Media Tanam Praktikum',
            'measurement_method' => 'Nilai parameter yang dilaporkan perangkat sensor.',
            'verification_status' => 'Acuan Awal Praktikum (Perlu Kalibrasi & Validasi)',
            'measurement_caveat' => 'Rentang acuan awal untuk kebutuhan praktikum. Pembacaan sensor lapangan perlu diverifikasi terhadap kondisi riil media tanam.',
        ],
        'moisture' => [
            'parameter' => 'Kelembapan Tanah',
            'key' => 'moisture',
            'ideal_min' => 45.0,
            'ideal_max' => 65.0,
            'unit' => '%',
            'step' => 1,
            'scale_min' => 0,
            'scale_max' => 100,
            'critical_low' => 30.0,
            'critical_high' => 80.0,
            'sublabel' => 'Volumetric water (VWC)',
            'definition' => 'Air pori tanah untuk metabolisme dan turgor sel.',
            'importance' => 'Menjaga pasokan air dan metabolisme daun.',
            'riskNote' => 'Terlalu kering memicu layu; jenuh air memicu busuk akar.',
            'low_implication' => 'Kelembaban rendah (stres kekeringan, turgor menurun)',
            'high_implication' => 'Kelembaban tinggi (aerasi media berkurang, risiko busuk akar)',
            'source_title' => 'Preset Acuan Aplikasi (Praktikum ATPH)',
            'crop_applicability' => 'Hortikultura Solanaceae pada Fase Vegetatif-Generatif',
            'growing_medium' => 'Substrat Campuran Organik / Tanah',
            'measurement_method' => 'Nilai parameter yang dilaporkan perangkat sensor.',
            'verification_status' => 'Acuan Awal Praktikum (Perlu Kalibrasi & Validasi)',
            'measurement_caveat' => 'Rentang acuan awal untuk kebutuhan praktikum. Nilai kelembapan tanah dipengaruhi porositas dan kelembaban media tanam.',
        ],
        'ec' => [
            'parameter' => 'EC Tanah',
            'key' => 'ec',
            'ideal_min' => 1000.0,
            'ideal_max' => 2200.0,
            'unit' => 'µS/cm',
            'step' => 50,
            'scale_min' => 0,
            'scale_max' => 4000,
            'critical_low' => 800.0,
            'critical_high' => 2600.0,
            'sublabel' => 'Indeks kepekatan pupuk',
            'definition' => 'Konsentrasi ion garam pupuk terlarut pada media.',
            'importance' => 'Panduan dosis kepekatan larutan fertigasi tanaman.',
            'riskNote' => 'EC pekat membakar akar; terlalu rendah defisit nutrisi.',
            'low_implication' => 'Kepekatan ion rendah (defisit larutan hara)',
            'high_implication' => 'Kepekatan ion tinggi (tekanan osmotik tinggi, risiko stres akar)',
            'source_title' => 'Preset Acuan Aplikasi (Praktikum ATPH)',
            'crop_applicability' => 'Tanaman Sayuran Buah (Tomat Ceri, Melon, Cabai)',
            'growing_medium' => 'Substrat Organik / Fertigasi Tetes',
            'measurement_method' => 'Nilai parameter yang dilaporkan perangkat sensor.',
            'verification_status' => 'Acuan Awal Praktikum (Perlu Kalibrasi & Validasi)',
            'measurement_caveat' => 'Rentang acuan awal untuk kebutuhan praktikum. Mengukur kepekatan ion terlarut media tanam, bukan hasil uji pasta jenuh laboratorium.',
        ],
        'temperature' => [
            'parameter' => 'Suhu Tanah',
            'key' => 'temperature',
            'ideal_min' => 22.0,
            'ideal_max' => 29.0,
            'unit' => '°C',
            'step' => 0.5,
            'scale_min' => 10,
            'scale_max' => 45,
            'critical_low' => 18.0,
            'critical_high' => 34.0,
            'sublabel' => 'Aktivitas biologis tanah',
            'definition' => 'Suhu zona perakaran penunjang respirasi dan enzim.',
            'importance' => 'Menjaga laju absorpsi air dan mikroba perombak.',
            'riskNote' => 'Panas ekstrem (> 30°C) memicu stres dehidrasi tanaman.',
            'low_implication' => 'Suhu rendah (aktivitas perakaran dan respirasi melambat)',
            'high_implication' => 'Suhu tinggi (transpirasi tinggi, stres panas perakaran)',
            'source_title' => 'Preset Acuan Aplikasi (Praktikum ATPH)',
            'crop_applicability' => 'Hortikultura Tropis Dataran Menengah-Tinggi',
            'growing_medium' => 'Semua Jenis Media Tanam Substrat',
            'measurement_method' => 'Nilai parameter yang dilaporkan perangkat sensor.',
            'verification_status' => 'Acuan Awal Praktikum (Perlu Kalibrasi & Validasi)',
            'measurement_caveat' => 'Rentang acuan awal untuk kebutuhan praktikum. Mengukur suhu pada titik penancapan sensor.',
        ],
        'nitrogen' => [
            'parameter' => 'Nitrogen (N)',
            'key' => 'nitrogen',
            'ideal_min' => 40.0,
            'ideal_max' => 120.0,
            'unit' => 'mg/kg',
            'step' => 5,
            'scale_min' => 0,
            'scale_max' => 200,
            'critical_low' => 20.0,
            'critical_high' => 160.0,
            'sublabel' => 'Pertumbuhan vegetatif',
            'definition' => 'Hara pembentuk klorofil dan biomassa daun hijau.',
            'importance' => 'Mendorong ekspansi daun dan fotosintesis aktif.',
            'riskNote' => 'Defisiensi memicu daun menguning; berlebih rentan hama.',
            'low_implication' => 'Defisiensi N (daun menguning, vegetatif terhambat)',
            'high_implication' => 'Kelebihan N (vegetatif berlebih, jaringan rentan rebah)',
            'source_title' => 'Preset Acuan Aplikasi (Praktikum ATPH)',
            'crop_applicability' => 'Monitoring Tren Relatif Ketersediaan Pupuk',
            'growing_medium' => 'Substrat Tanah Padat dan Campuran Organik',
            'measurement_method' => 'Nilai parameter yang dilaporkan perangkat sensor.',
            'verification_status' => 'Estimasi Lapangan (Bukan Pengganti Uji Laboratorium Kimia Tanah Basah)',
            'measurement_caveat' => 'Rentang acuan awal untuk kebutuhan praktikum. Nilai yang dilaporkan merupakan estimasi sensor lapangan, bukan uji laboratorium kimia tanah basah (Kjeldahl).',
        ],
        'phosphorus' => [
            'parameter' => 'Fosfor (P)',
            'key' => 'phosphorus',
            'ideal_min' => 25.0,
            'ideal_max' => 60.0,
            'unit' => 'mg/kg',
            'step' => 5,
            'scale_min' => 0,
            'scale_max' => 100,
            'critical_low' => 15.0,
            'critical_high' => 85.0,
            'sublabel' => 'Energi dan perakaran',
            'definition' => 'Penyusun energi (ATP) dan inisiasi akar serta bunga.',
            'importance' => 'Mempercepat perakaran awal dan pembungaan.',
            'riskNote' => 'Kekurangan memicu akar kerdil dan daun keunguan.',
            'low_implication' => 'Defisiensi P (perakaran terhambat, pembungaan lambat)',
            'high_implication' => 'Kelebihan P (dapat menghambat serapan mikronutrien Zn/Fe)',
            'source_title' => 'Preset Acuan Aplikasi (Praktikum ATPH)',
            'crop_applicability' => 'Monitoring Tren Relatif Ketersediaan Pupuk',
            'growing_medium' => 'Substrat Tanah Padat dan Campuran Organik',
            'measurement_method' => 'Nilai parameter yang dilaporkan perangkat sensor.',
            'verification_status' => 'Estimasi Lapangan (Bukan Pengganti Uji Laboratorium Kimia Tanah Basah)',
            'measurement_caveat' => 'Rentang acuan awal untuk kebutuhan praktikum. Nilai yang dilaporkan merupakan estimasi sensor lapangan, bukan uji laboratorium (Bray/Olsen).',
        ],
        'potassium' => [
            'parameter' => 'Kalium (K)',
            'key' => 'potassium',
            'ideal_min' => 100.0,
            'ideal_max' => 200.0,
            'unit' => 'mg/kg',
            'step' => 10,
            'scale_min' => 0,
            'scale_max' => 300,
            'critical_low' => 50.0,
            'critical_high' => 260.0,
            'sublabel' => 'Kekebalan dan kualitas buah',
            'definition' => 'Pengatur turgor stomata, bobot buah, dan imunitas.',
            'importance' => 'Meningkatkan ketahanan stres dan mutu panen.',
            'riskNote' => 'Kekurangan memicu tepi daun hangus dan buah kecil.',
            'low_implication' => 'Defisiensi K (tepi daun klorosis/nekrosis, batang lemah)',
            'high_implication' => 'Kelebihan K (dapat menghambat serapan kation Mg/Ca)',
            'source_title' => 'Preset Acuan Aplikasi (Praktikum ATPH)',
            'crop_applicability' => 'Monitoring Tren Relatif Ketersediaan Pupuk',
            'growing_medium' => 'Substrat Tanah Padat dan Campuran Organik',
            'measurement_method' => 'Nilai parameter yang dilaporkan perangkat sensor.',
            'verification_status' => 'Estimasi Lapangan (Bukan Pengganti Uji Laboratorium Kimia Tanah Basah)',
            'measurement_caveat' => 'Rentang acuan awal untuk kebutuhan praktikum. Nilai yang dilaporkan merupakan estimasi sensor lapangan, bukan uji laboratorium (AAS/Flame Photometer).',
        ],
    ];

    /**
     * Get default form threshold key-value pairs matching input field names.
     *
     * @return array<string, float>
     */
    public static function defaultFormThresholds(): array
    {
        return [
            'minPH' => (float) self::DEFAULTS['ph']['ideal_min'],
            'maxPH' => (float) self::DEFAULTS['ph']['ideal_max'],
            'minMoisture' => (float) self::DEFAULTS['moisture']['ideal_min'],
            'maxMoisture' => (float) self::DEFAULTS['moisture']['ideal_max'],
            'minEC' => (float) self::DEFAULTS['ec']['ideal_min'],
            'maxEC' => (float) self::DEFAULTS['ec']['ideal_max'],
            'minTemperature' => (float) self::DEFAULTS['temperature']['ideal_min'],
            'maxTemperature' => (float) self::DEFAULTS['temperature']['ideal_max'],
            'minNitrogen' => (float) self::DEFAULTS['nitrogen']['ideal_min'],
            'maxNitrogen' => (float) self::DEFAULTS['nitrogen']['ideal_max'],
            'minPhosphorus' => (float) self::DEFAULTS['phosphorus']['ideal_min'],
            'maxPhosphorus' => (float) self::DEFAULTS['phosphorus']['ideal_max'],
            'minPotassium' => (float) self::DEFAULTS['potassium']['ideal_min'],
            'maxPotassium' => (float) self::DEFAULTS['potassium']['ideal_max'],
        ];
    }

    /**
     * Check if a given school has configured custom sensor thresholds.
     */
    public function isCustomizedForSchool(?int $schoolId): bool
    {
        if (! $schoolId) {
            return false;
        }

        $setting = SchoolSetting::where('school_id', $schoolId)->first();

        return $setting && is_array($setting->sensor_thresholds) && ! empty($setting->sensor_thresholds);
    }

    /**
     * Resolve authoritative thresholds for a given school, merging stored settings with default presets.
     *
     * @return array<string, array<string, mixed>>
     */
    public function resolveForSchool(?int $schoolId): array
    {
        $resolved = self::DEFAULTS;
        foreach (array_keys($resolved) as $key) {
            $resolved[$key]['is_customized'] = false;
            $resolved[$key]['source_label'] = 'Preset Acuan Aplikasi';
        }

        if (! $schoolId) {
            return $resolved;
        }

        $setting = SchoolSetting::where('school_id', $schoolId)->first();
        if (! $setting || ! is_array($setting->sensor_thresholds)) {
            return $resolved;
        }

        $th = $setting->sensor_thresholds;

        // pH
        if (isset($th['minPH'])) {
            $resolved['ph']['ideal_min'] = (float) $th['minPH'];
            $resolved['ph']['is_customized'] = true;
            $resolved['ph']['source_label'] = 'Disesuaikan Sekolah';
        }
        if (isset($th['maxPH'])) {
            $resolved['ph']['ideal_max'] = (float) $th['maxPH'];
            $resolved['ph']['is_customized'] = true;
            $resolved['ph']['source_label'] = 'Disesuaikan Sekolah';
        }

        // Moisture / Lengas
        if (isset($th['minMoisture'])) {
            $resolved['moisture']['ideal_min'] = (float) $th['minMoisture'];
            $resolved['moisture']['is_customized'] = true;
            $resolved['moisture']['source_label'] = 'Disesuaikan Sekolah';
        }
        if (isset($th['maxMoisture'])) {
            $resolved['moisture']['ideal_max'] = (float) $th['maxMoisture'];
            $resolved['moisture']['is_customized'] = true;
            $resolved['moisture']['source_label'] = 'Disesuaikan Sekolah';
        }

        // EC
        if (isset($th['minEC'])) {
            $resolved['ec']['ideal_min'] = (float) $th['minEC'];
            $resolved['ec']['is_customized'] = true;
            $resolved['ec']['source_label'] = 'Disesuaikan Sekolah';
        }
        if (isset($th['maxEC'])) {
            $resolved['ec']['ideal_max'] = (float) $th['maxEC'];
            $resolved['ec']['is_customized'] = true;
            $resolved['ec']['source_label'] = 'Disesuaikan Sekolah';
        }

        // Temperature
        if (isset($th['minTemperature'])) {
            $resolved['temperature']['ideal_min'] = (float) $th['minTemperature'];
            $resolved['temperature']['is_customized'] = true;
            $resolved['temperature']['source_label'] = 'Disesuaikan Sekolah';
        }
        if (isset($th['maxTemperature'])) {
            $resolved['temperature']['ideal_max'] = (float) $th['maxTemperature'];
            $resolved['temperature']['is_customized'] = true;
            $resolved['temperature']['source_label'] = 'Disesuaikan Sekolah';
        }

        // Nitrogen
        if (isset($th['minNitrogen'])) {
            $resolved['nitrogen']['ideal_min'] = (float) $th['minNitrogen'];
            $resolved['nitrogen']['is_customized'] = true;
            $resolved['nitrogen']['source_label'] = 'Disesuaikan Sekolah';
        }
        if (isset($th['maxNitrogen'])) {
            $resolved['nitrogen']['ideal_max'] = (float) $th['maxNitrogen'];
            $resolved['nitrogen']['is_customized'] = true;
            $resolved['nitrogen']['source_label'] = 'Disesuaikan Sekolah';
        }

        // Phosphorus
        if (isset($th['minPhosphorus'])) {
            $resolved['phosphorus']['ideal_min'] = (float) $th['minPhosphorus'];
            $resolved['phosphorus']['is_customized'] = true;
            $resolved['phosphorus']['source_label'] = 'Disesuaikan Sekolah';
        }
        if (isset($th['maxPhosphorus'])) {
            $resolved['phosphorus']['ideal_max'] = (float) $th['maxPhosphorus'];
            $resolved['phosphorus']['is_customized'] = true;
            $resolved['phosphorus']['source_label'] = 'Disesuaikan Sekolah';
        }

        // Potassium
        if (isset($th['minPotassium'])) {
            $resolved['potassium']['ideal_min'] = (float) $th['minPotassium'];
            $resolved['potassium']['is_customized'] = true;
            $resolved['potassium']['source_label'] = 'Disesuaikan Sekolah';
        }
        if (isset($th['maxPotassium'])) {
            $resolved['potassium']['ideal_max'] = (float) $th['maxPotassium'];
            $resolved['potassium']['is_customized'] = true;
            $resolved['potassium']['source_label'] = 'Disesuaikan Sekolah';
        }

        return $resolved;
    }

    /**
     * Resolve authoritative thresholds with drawer context hierarchy:
     * 1. CropType on active Media (or legacy plant name match)
     * 2. SoilType on active Media (when substrate-only or parameter omitted by CropType)
     * 3. SchoolSetting overrides
     * 4. Safe ATPH application defaults
     *
     * @return array<string, array<string, mixed>>
     */
    public function resolveForContext(?int $schoolId, ?Media $media = null, ?CropType $explicitCrop = null): array
    {
        $resolved = $this->resolveForSchool($schoolId);

        if (! $media && ! $explicitCrop) {
            return $resolved;
        }

        $soil = $media?->soilType;
        $crop = $explicitCrop ?? $media?->cropType;

        if (! $crop && $media) {
            $plants = is_array($media->plants) ? $media->plants : [];
            $firstPlant = ! empty($plants) ? trim((string) reset($plants)) : '';
            if ($firstPlant !== '') {
                $effectiveSchoolId = $schoolId ?? ($media->school_id ? (int) $media->school_id : null);
                $crop = CropType::with('parent')
                    ->forSchool($effectiveSchoolId)
                    ->whereRaw('LOWER(name) = ?', [mb_strtolower($firstPlant, 'UTF-8')])
                    ->orderByRaw('CASE WHEN is_global = false THEN 0 ELSE 1 END')
                    ->first();
            }
        }

        if ($soil) {
            $soilLabel = "Substrat: {$soil->name}";
            $this->applyContextualRange($resolved, 'ph', $soil->ideal_ph_min, $soil->ideal_ph_max, $soilLabel, $soil->name);
            $this->applyContextualRange($resolved, 'moisture', $soil->ideal_moisture_min, $soil->ideal_moisture_max, $soilLabel, $soil->name);
            $this->applyContextualRange($resolved, 'ec', $soil->ideal_ec_min, $soil->ideal_ec_max, $soilLabel, $soil->name);
        }

        if ($crop) {
            $cropLabel = "Komoditas: {$crop->name}";

            $this->applyContextualRange(
                $resolved,
                'ph',
                $crop->optimal_ph_min,
                $crop->optimal_ph_max,
                $cropLabel,
                null,
                $crop->name
            );
            $cropMoistureMin = $crop->optimal_moisture_min;
            $cropMoistureMax = $crop->optimal_moisture_max;
            $moistureLabel = $cropLabel;
            $moistureSoilName = null;

            if (
                $soil
                && $soil->ideal_moisture_min !== null
                && $soil->ideal_moisture_max !== null
                && $cropMoistureMin !== null
                && $cropMoistureMax !== null
            ) {
                $intersectMin = max((float) $cropMoistureMin, (float) $soil->ideal_moisture_min);
                $intersectMax = min((float) $cropMoistureMax, (float) $soil->ideal_moisture_max);

                if ($intersectMin < $intersectMax) {
                    $cropMoistureMin = $intersectMin;
                    $cropMoistureMax = $intersectMax;
                    $moistureLabel = "{$cropLabel} × Substrat: {$soil->name}";
                    $moistureSoilName = $soil->name;
                }
            }

            $this->applyContextualRange(
                $resolved,
                'moisture',
                $cropMoistureMin,
                $cropMoistureMax,
                $moistureLabel,
                $moistureSoilName,
                $crop->name
            );
            $this->applyContextualRange(
                $resolved,
                'ec',
                $crop->optimal_ec_min,
                $crop->optimal_ec_max,
                $cropLabel,
                null,
                $crop->name
            );
            $this->applyContextualRange(
                $resolved,
                'temperature',
                $crop->optimal_temp_min,
                $crop->optimal_temp_max,
                $cropLabel,
                null,
                $crop->name
            );
            $this->applyContextualRange(
                $resolved,
                'nitrogen',
                $crop->optimal_n_min,
                $crop->optimal_n_max,
                $cropLabel,
                null,
                $crop->name
            );
            $this->applyContextualRange(
                $resolved,
                'phosphorus',
                $crop->optimal_p_min,
                $crop->optimal_p_max,
                $cropLabel,
                null,
                $crop->name
            );
            $this->applyContextualRange(
                $resolved,
                'potassium',
                $crop->optimal_k_min,
                $crop->optimal_k_max,
                $cropLabel,
                null,
                $crop->name
            );
        }

        return $resolved;
    }

    /**
     * Describe the active threshold source for UI banners and audit clarity.
     *
     * @return array{mode: string, label: string, crop_name: string|null, soil_name: string|null}
     */
    public function describeContextSource(?int $schoolId, ?Media $media = null, ?CropType $explicitCrop = null): array
    {
        $soil = $media?->soilType;
        $crop = $explicitCrop ?? $media?->cropType;
        $cropName = $crop?->name ?? ($media?->primary_plant_name);

        if ($cropName) {
            return [
                'mode' => 'crop',
                'label' => "Acuan Komoditas: {$cropName}".($soil ? " (Substrat: {$soil->name})" : ''),
                'crop_name' => $cropName,
                'soil_name' => $soil?->name,
            ];
        }

        if ($soil) {
            return [
                'mode' => 'substrate',
                'label' => "Acuan Substrat: {$soil->name} (Uji Tanah Tanpa Tanaman)",
                'crop_name' => null,
                'soil_name' => $soil->name,
            ];
        }

        if ($this->isCustomizedForSchool($schoolId)) {
            return [
                'mode' => 'school',
                'label' => 'Standar Ambang Batas Sekolah',
                'crop_name' => null,
                'soil_name' => null,
            ];
        }

        return [
            'mode' => 'default',
            'label' => 'Standar ATPH 4.0',
            'crop_name' => null,
            'soil_name' => null,
        ];
    }

    private function applyContextualRange(
        array &$resolved,
        string $key,
        mixed $minVal,
        mixed $maxVal,
        string $sourceLabel,
        ?string $growingMedium = null,
        ?string $cropName = null
    ): void {
        if (! isset($resolved[$key]) || $minVal === null || $maxVal === null) {
            return;
        }

        $min = (float) $minVal;
        $max = (float) $maxVal;
        if ($max <= $min) {
            return;
        }

        $resolved[$key]['ideal_min'] = $min;
        $resolved[$key]['ideal_max'] = $max;
        $resolved[$key]['is_customized'] = true;
        $resolved[$key]['source_label'] = $sourceLabel;

        if ($growingMedium !== null) {
            $resolved[$key]['growing_medium'] = $growingMedium;
        }
        if ($cropName !== null) {
            $resolved[$key]['crop_applicability'] = $cropName;
        }

        $span = $max - $min;
        $scaleMin = (float) ($resolved[$key]['scale_min'] ?? 0);
        $scaleMax = (float) ($resolved[$key]['scale_max'] ?? ($max * 2));

        [$critLow, $critHigh] = match ($key) {
            'ph' => [max($scaleMin, round($min - 0.5, 2)), min($scaleMax, round($max + 0.8, 2))],
            'moisture' => [max(0.0, round($min - 15.0, 1)), min(100.0, round($max + 15.0, 1))],
            'temperature' => [max($scaleMin, round($min - 4.0, 1)), min($scaleMax, round($max + 4.0, 1))],
            default => [max(0.0, round($min - ($span * 0.35), 1)), round($max + ($span * 0.35), 1)],
        };

        $resolved[$key]['critical_low'] = $critLow;
        $resolved[$key]['critical_high'] = $critHigh;
    }

    /**
     * Evaluate a single parameter against its resolved threshold.
     *
     * @param  string  $paramKey  e.g. 'ph', 'moisture', 'ec', 'temperature', 'nitrogen', 'phosphorus', 'potassium'
     * @param  float|null  $val  Sensor numeric value
     * @param  array  $threshold  Resolved parameter threshold definition
     * @return array{status: string, label: string, badge_class: string, is_optimal: bool}
     */
    public function evaluateValue(string $paramKey, ?float $val, array $threshold): array
    {
        if ($val === null) {
            return [
                'status' => 'optimal',
                'status_code' => 'no_data',
                'label' => 'Belum ada data',
                'short_label' => 'Belum ada data',
                'badge_class' => 'text-slate-400 bg-slate-100',
                'is_optimal' => false,
            ];
        }

        $idealMin = (float) ($threshold['ideal_min'] ?? 0);
        $idealMax = (float) ($threshold['ideal_max'] ?? 100);
        $critLow = (float) ($threshold['critical_low'] ?? ($idealMin * 0.8));
        $critHigh = (float) ($threshold['critical_high'] ?? ($idealMax * 1.2));

        if ($val >= $idealMin && $val <= $idealMax) {
            return [
                'status' => 'optimal',
                'status_code' => 'optimal',
                'label' => 'Ideal',
                'short_label' => 'Ideal',
                'badge_class' => 'text-emerald-700 bg-emerald-50',
                'is_optimal' => true,
            ];
        }

        if ($val < $idealMin) {
            $isCritical = $val <= $critLow;

            return [
                'status' => $isCritical ? 'critical' : 'warning',
                'status_code' => 'low',
                'label' => match ($paramKey) {
                    'ph' => $isCritical ? 'Masam Ekstrem' : 'Agak Masam',
                    'moisture' => $isCritical ? 'Kering Kritis' : 'Rendah',
                    'ec' => $isCritical ? 'Defisit Ekstrem' : 'Rendah/Defisit',
                    'temperature' => $isCritical ? 'Dingin Kritis' : 'Rendah',
                    'nitrogen', 'phosphorus', 'potassium' => $isCritical ? 'Defisiensi Berat' : 'Defisiensi',
                    default => 'Rendah',
                },
                'short_label' => 'Di bawah rentang',
                'badge_class' => $isCritical ? 'text-rose-700 bg-rose-50' : 'text-amber-700 bg-amber-50',
                'is_optimal' => false,
            ];
        }

        // val > idealMax
        $isCritical = $val >= $critHigh;

        return [
            'status' => $isCritical ? 'critical' : 'warning',
            'status_code' => 'high',
            'label' => match ($paramKey) {
                'ph' => $isCritical ? 'Alkali Ekstrem' : 'Alkali/Basa',
                'moisture' => $isCritical ? 'Jenuh Kritis' : 'Tinggi',
                'ec' => $isCritical ? 'Salin Ekstrem' : 'Salin Pekat',
                'temperature' => $isCritical ? 'Panas Kritis' : 'Tinggi',
                'nitrogen' => $isCritical ? 'Toksisitas' : 'Berlebih',
                'phosphorus' => $isCritical ? 'Fiksasi Tinggi' : 'Tinggi',
                'potassium' => $isCritical ? 'Antagonis' : 'Tinggi',
                default => 'Tinggi',
            },
            'short_label' => 'Di atas rentang',
            'badge_class' => $isCritical ? 'text-rose-700 bg-rose-50' : 'text-amber-700 bg-amber-50',
            'is_optimal' => false,
        ];
    }

    /**
     * Evaluate all 7 parameters from a telemetry reading map.
     *
     * @param  array<string, float|null>  $telemetry  Map containing 'ph', 'humidity' (or 'moisture'), 'ec', 'temperature', 'nitrogen', 'phosphorus', 'potassium'
     * @param  array<string, array<string, mixed>>  $thresholds
     * @return array<string, array{status: string, label: string, badge_class: string, is_optimal: bool}>
     */
    public function evaluateAll(array $telemetry, array $thresholds): array
    {
        $evaluations = [];

        $map = [
            'ph' => $telemetry['ph'] ?? null,
            'moisture' => $telemetry['humidity'] ?? ($telemetry['moisture'] ?? null),
            'ec' => $telemetry['ec'] ?? null,
            'temperature' => $telemetry['temperature'] ?? null,
            'nitrogen' => $telemetry['nitrogen'] ?? null,
            'phosphorus' => $telemetry['phosphorus'] ?? null,
            'potassium' => $telemetry['potassium'] ?? null,
        ];

        foreach ($map as $key => $val) {
            $threshold = $thresholds[$key] ?? self::DEFAULTS[$key];
            $evaluations[$key] = $this->evaluateValue($key, $val !== null ? (float) $val : null, $threshold);
        }

        return $evaluations;
    }

    /**
     * Calculate an overall Soil Health Index score (30 - 100), or null if no fresh live hardware telemetry.
     */
    public function calculateHealthScore(array $telemetry, array $thresholds, bool $isLive): ?int
    {
        if (! $isLive) {
            return null;
        }

        $evaluations = $this->evaluateAll($telemetry, $thresholds);
        $score = 100;

        foreach ($evaluations as $key => $eval) {
            if ($eval['is_optimal']) {
                continue;
            }
            if ($eval['status'] === 'critical') {
                $score -= match ($key) {
                    'ph', 'moisture' => 15,
                    default => 10,
                };
            } elseif ($eval['status'] === 'warning') {
                $score -= match ($key) {
                    'ph', 'moisture' => 8,
                    default => 5,
                };
            }
        }

        return max(30, min(100, $score));
    }
}
