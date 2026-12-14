<?php

namespace App\Services;

use App\Models\ActivitySchedule;
use App\Models\CropType;
use App\Models\Device;
use App\Models\Media;
use App\Models\SoilType;
use App\Models\TelemetryReading;
use App\Services\Academic\ScheduleContextResolver;

class PlantConditionEvaluator
{
    /**
     * Evaluate suitability condition for a list of plants based on soil telemetry
     * and dynamic CropType / SoilType agronomic benchmarks.
     * Guaranteed null-safe: handles empty database and missing sensors without crashing.
     *
     * @param  array<string>  $plants
     * @return array<int, array{tanaman: string, kondisi: string, status?: string, sumber_acuan?: string}>
     */
    public function evaluate(
        array $plants,
        ?TelemetryReading $reading = null,
        ?SoilType $soilType = null,
        ?int $schoolId = null
    ): array {
        if (empty($plants)) {
            return [];
        }

        // Load visible CropTypes (global + school-specific) and prefer school custom over global on exact name match
        $cropMap = $this->resolveCropMap($schoolId);

        $hasTelemetry = $reading !== null;
        $ph = $hasTelemetry ? (float) ($reading->ph ?? 6.5) : 6.5;
        $humid = $hasTelemetry ? (float) ($reading->humidity ?? 70.0) : 70.0;
        $n = $hasTelemetry ? (float) ($reading->nitrogen ?? 0.0) : 0.0;
        $p = $hasTelemetry ? (float) ($reading->phosphorus ?? 0.0) : 0.0;
        $k = $hasTelemetry ? (float) ($reading->potassium ?? 0.0) : 0.0;
        $ec = $hasTelemetry ? (float) ($reading->ec ?? 0.0) : 0.0;
        $temp = $hasTelemetry ? (float) ($reading->temperature ?? 27.0) : 27.0;

        $results = [];

        foreach ($plants as $plant) {
            $plantName = trim((string) $plant);
            if ($plantName === '') {
                continue;
            }

            $crop = $this->matchCrop($plantName, $cropMap);
            $results[] = $this->evaluateSinglePlant($plantName, $crop, $reading, $soilType);
        }

        return $results;
    }

    /**
     * Evaluate a Media plot (supporting explicit crop_type_id, legacy plants[], or substrate-only mode without plant).
     *
     * @return array<int, array{tanaman: string, kondisi: string, status?: string, sumber_acuan?: string}>
     */
    public function evaluateMedia(Media $media, ?TelemetryReading $reading = null): array
    {
        $schoolId = $media->school_id ? (int) $media->school_id : null;
        $soilType = $media->soilType;
        $crop = $media->cropType;

        if ($crop) {
            return [$this->evaluateSinglePlant($crop->name, $crop, $reading, $soilType)];
        }

        $plants = is_array($media->plants) ? array_values(array_filter(array_map('trim', $media->plants))) : [];
        if (! empty($plants)) {
            return $this->evaluate([$plants[0]], $reading, $soilType, $schoolId);
        }

        $thresholds = $this->resolveThresholds(null, $soilType);
        $sourceLabel = $this->resolveSourceLabel(null, $soilType);
        $label = $soilType ? "Uji Substrat ({$soilType->name})" : 'Uji Substrat (Tanpa Tanaman)';

        if ($reading === null) {
            $kondisi = "Mode uji substrat tanpa tanaman. Menggunakan acuan {$sourceLabel}: "
                ."pH {$thresholds['ph_min']}–{$thresholds['ph_max']}, "
                ."kelembapan {$thresholds['moisture_min']}–{$thresholds['moisture_max']}%, "
                ."EC {$thresholds['ec_min']}–{$thresholds['ec_max']} µS/cm.";

            return [[
                'tanaman' => $label,
                'kondisi' => $kondisi,
                'status' => 'pending',
                'sumber_acuan' => $sourceLabel,
            ]];
        }

        return [$this->evaluateSinglePlant($label, null, $reading, $soilType)];
    }

    /**
     * Evaluate a single plant or substrate-only target against a telemetry reading.
     *
     * @return array{tanaman: string, kondisi: string, status: string, sumber_acuan: string}
     */
    private function evaluateSinglePlant(
        string $plantName,
        ?CropType $crop,
        ?TelemetryReading $reading,
        ?SoilType $soilType
    ): array {
        $hasTelemetry = $reading !== null;
        $ph = $hasTelemetry ? (float) ($reading->ph ?? 6.5) : 6.5;
        $humid = $hasTelemetry ? (float) ($reading->humidity ?? 70.0) : 70.0;
        $n = $hasTelemetry ? (float) ($reading->nitrogen ?? 0.0) : 0.0;
        $p = $hasTelemetry ? (float) ($reading->phosphorus ?? 0.0) : 0.0;
        $k = $hasTelemetry ? (float) ($reading->potassium ?? 0.0) : 0.0;
        $ec = $hasTelemetry ? (float) ($reading->ec ?? 0.0) : 0.0;
        $temp = $hasTelemetry ? (float) ($reading->temperature ?? 27.0) : 27.0;

        $thresholds = $this->resolveThresholds($crop, $soilType);
        $sourceLabel = $this->resolveSourceLabel($crop, $soilType);

        if (! $hasTelemetry) {
            $soilInfo = $soilType ? " pada media {$soilType->name}" : '';
            $kondisi = "Data telemetri sensor stasiun belum tercatat{$soilInfo}. Menggunakan acuan {$sourceLabel} untuk {$plantName}: "
                ."pH {$thresholds['ph_min']}–{$thresholds['ph_max']}, "
                ."kelembapan {$thresholds['moisture_min']}–{$thresholds['moisture_max']}%, "
                ."EC {$thresholds['ec_min']}–{$thresholds['ec_max']} µS/cm, "
                ."suhu {$thresholds['temp_min']}–{$thresholds['temp_max']}°C.";

            return [
                'tanaman' => $plantName,
                'kondisi' => $kondisi,
                'status' => 'pending',
                'sumber_acuan' => $sourceLabel,
            ];
        }

        $deviations = 0;

        if ($ph < $thresholds['ph_min']) {
            $phStatus = 'asam';
            $deviations++;
        } elseif ($ph > $thresholds['ph_max']) {
            $phStatus = 'basa';
            $deviations++;
        } else {
            $phStatus = 'ideal';
        }

        if ($humid < $thresholds['moisture_min']) {
            $humidStatus = 'kering';
            $deviations++;
        } elseif ($humid > $thresholds['moisture_max']) {
            $humidStatus = 'sangat lembap';
            $deviations++;
        } else {
            $humidStatus = 'optimal';
        }

        if ($temp < $thresholds['temp_min']) {
            $tempStatus = 'dingin';
            $deviations++;
        } elseif ($temp > $thresholds['temp_max']) {
            $tempStatus = 'panas';
            $deviations++;
        } else {
            $tempStatus = 'normal';
        }

        $ecStatus = 'ideal';
        if ($ec > 0) {
            if ($ec < $thresholds['ec_min']) {
                $ecStatus = 'hara rendah';
                $deviations++;
            } elseif ($ec > $thresholds['ec_max']) {
                $ecStatus = 'kepekatan tinggi';
                $deviations++;
            }
        }

        $nStatus = $this->evaluateNutrient($n, $thresholds['n_min'], $thresholds['n_max'], $deviations);
        $pStatus = $this->evaluateNutrient($p, $thresholds['p_min'], $thresholds['p_max'], $deviations);
        $kStatus = $this->evaluateNutrient($k, $thresholds['k_min'], $thresholds['k_max'], $deviations);

        $overallStatus = match (true) {
            $deviations === 0 => 'optimal',
            $deviations <= 2 => 'warning',
            default => 'critical',
        };

        $soilContext = $soilType ? " [Media: {$soilType->name}]" : '';
        $npkText = "Hara N: {$n} ({$nStatus}), P: {$p} ({$pStatus}), K: {$k} ({$kStatus}) mg/kg.";
        $kondisi = "Kondisi untuk {$plantName}{$soilContext} (acuan {$sourceLabel}): "
            ."pH {$ph} ({$phStatus}; ideal {$thresholds['ph_min']}–{$thresholds['ph_max']}), "
            ."kelembapan {$humid}% ({$humidStatus}; ideal {$thresholds['moisture_min']}–{$thresholds['moisture_max']}%), "
            ."suhu {$temp}°C ({$tempStatus}), "
            ."EC {$ec} µS/cm ({$ecStatus}). "
            .$npkText;

        return [
            'tanaman' => $plantName,
            'kondisi' => $kondisi,
            'status' => $overallStatus,
            'sumber_acuan' => $sourceLabel,
        ];
    }

    /**
     * Build a lookup map of lowercase crop name => CropType, prioritizing school-specific entries.
     *
     * @return array<string, CropType>
     */
    private function resolveCropMap(?int $schoolId): array
    {
        $crops = CropType::with('parent')->forSchool($schoolId)->get();
        $map = [];

        foreach ($crops as $crop) {
            $key = mb_strtolower(trim($crop->name), 'UTF-8');
            if (! isset($map[$key])) {
                $map[$key] = $crop;

                continue;
            }

            // Prefer school-specific custom crop over global preset on exact name match
            if (! $crop->is_global && $schoolId && (int) $crop->school_id === $schoolId) {
                $map[$key] = $crop;
            }
        }

        return $map;
    }

    /**
     * Intelligently match a specific plant/plot name (e.g., 'Cabai Merah Keriting', 'Tomat', 'Selada')
     * to a registered CropType (macro commodity group or school custom cultivar).
     *
     * @param  array<string, CropType>  $cropMap
     */
    private function matchCrop(string $plantName, array $cropMap): ?CropType
    {
        $normalized = mb_strtolower(trim($plantName), 'UTF-8');

        // 1. Direct exact match
        if (isset($cropMap[$normalized])) {
            return $cropMap[$normalized];
        }

        // 2. Keyword heuristic mapping to vocational macro commodity groups
        $keywordPatterns = [
            'sayuran buah' => ['cabai', 'cabe', 'tomat', 'terung', 'terong', 'mentimun', 'timun', 'paprika', 'pare', 'buncis', 'kacang panjang'],
            'sayuran daun' => ['selada', 'bayam', 'pakcoy', 'pak choy', 'kangkung', 'sawi', 'caisim', 'kubis', 'kol', 'seledri', 'bawang daun', 'prei', 'kailan'],
            'buah semusim' => ['melon', 'semangka', 'stroberi', 'strawberry', 'blewah'],
            'umbi-umbian' => ['kentang', 'wortel', 'singkong', 'ubi', 'talas', 'bawang merah', 'bawang putih', 'umbi'],
            'serealia & biji' => ['padi', 'jagung', 'kedelai', 'sorgum', 'kacang tanah', 'kacang hijau', 'gandum', 'serealia'],
            'biofarmaka' => ['jahe', 'kunyit', 'temulawak', 'lengkuas', 'kencur', 'serai', 'biofarmaka', 'obat', 'rempah', 'kapulaga', 'temu'],
            'tanaman hias' => ['anggrek', 'aglonema', 'monstera', 'mawar', 'melati', 'krisan', 'sansevieria', 'florikultura'],
            'perkebunan' => ['kopi', 'kakao', 'coklat', 'teh', 'tebu', 'tembakau', 'karet', 'sawit', 'kelapa', 'vanili', 'nilam'],
        ];

        foreach ($keywordPatterns as $pattern => $keywords) {
            foreach ($keywords as $kw) {
                if (str_contains($normalized, $kw)) {
                    foreach ($cropMap as $crop) {
                        $cropNameLower = mb_strtolower($crop->name, 'UTF-8');
                        if (str_contains($cropNameLower, $pattern) || str_contains(mb_strtolower($crop->category, 'UTF-8'), $pattern)) {
                            return $crop;
                        }
                    }
                }
            }
        }

        // 3. Fallback partial substring matching against registered crop names or categories
        foreach ($cropMap as $nameKey => $crop) {
            if (str_contains($normalized, $nameKey) || str_contains($nameKey, $normalized)) {
                return $crop;
            }
        }

        return null;
    }

    /**
     * Resolve effective agronomic thresholds from per-crop CropType, SoilType, or safe defaults.
     *
     * @return array{ph_min: float, ph_max: float, moisture_min: float, moisture_max: float, temp_min: float, temp_max: float, ec_min: float, ec_max: float, n_min: float|null, n_max: float|null, p_min: float|null, p_max: float|null, k_min: float|null, k_max: float|null}
     */
    private function resolveThresholds(?CropType $crop, ?SoilType $soilType): array
    {
        return [
            'ph_min' => (float) ($crop?->optimal_ph_min ?? $soilType?->ideal_ph_min ?? 5.5),
            'ph_max' => (float) ($crop?->optimal_ph_max ?? $soilType?->ideal_ph_max ?? 7.5),
            'moisture_min' => (float) ($crop?->optimal_moisture_min ?? $soilType?->ideal_moisture_min ?? 50.0),
            'moisture_max' => (float) ($crop?->optimal_moisture_max ?? $soilType?->ideal_moisture_max ?? 85.0),
            'temp_min' => (float) ($crop?->optimal_temp_min ?? 20.0),
            'temp_max' => (float) ($crop?->optimal_temp_max ?? 33.0),
            'ec_min' => (float) ($crop?->optimal_ec_min ?? $soilType?->ideal_ec_min ?? 1000.0),
            'ec_max' => (float) ($crop?->optimal_ec_max ?? $soilType?->ideal_ec_max ?? 2500.0),
            'n_min' => $crop?->optimal_n_min !== null ? (float) $crop->optimal_n_min : null,
            'n_max' => $crop?->optimal_n_max !== null ? (float) $crop->optimal_n_max : null,
            'p_min' => $crop?->optimal_p_min !== null ? (float) $crop->optimal_p_min : null,
            'p_max' => $crop?->optimal_p_max !== null ? (float) $crop->optimal_p_max : null,
            'k_min' => $crop?->optimal_k_min !== null ? (float) $crop->optimal_k_min : null,
            'k_max' => $crop?->optimal_k_max !== null ? (float) $crop->optimal_k_max : null,
        ];
    }

    private function evaluateNutrient(float $value, ?float $min, ?float $max, int &$deviations): string
    {
        if ($value <= 0 || $min === null || $max === null) {
            return 'tercatat';
        }

        if ($value < $min) {
            $deviations++;

            return "kurang; ideal {$min}–{$max}";
        }

        if ($value > $max) {
            $deviations++;

            return "berlebih; ideal {$min}–{$max}";
        }

        return 'ideal';
    }

    private function resolveSourceLabel(?CropType $crop, ?SoilType $soilType): string
    {
        if ($crop) {
            return $crop->is_global ? "Standar {$crop->name}" : "Kustom Sekolah ({$crop->name})";
        }

        if ($soilType) {
            return $soilType->is_global ? 'Standar Jenis Tanah' : 'Racikan Tanah Sekolah';
        }

        return 'Estimasi Agronomi Standar';
    }

    /**
     * Resolve the active planting media plot for a device using 2-layer priority,
     * optionally scoped to a specific physical drawer slot (Media 1 / 2 / 3):
     * 1. Active practicum session override (media linked to the currently running schedule on this device).
     * 2. Permanent device cycle plot (latest media on this device without schedule binding).
     * 3. Legacy fallback (latest media on this device).
     *
     * @return array{media: Media|null, total_plots: int, resolution_mode: string|null}
     */
    public function resolveActiveMediaForDevice(
        Device $device,
        ?ActivitySchedule $activeSchedule = null,
        ?int $slot = null
    ): array {
        $validSlot = ($slot !== null && in_array($slot, [1, 2, 3], true)) ? $slot : null;

        $baseQuery = Media::with(['soilType', 'cropType.parent'])
            ->active()
            ->when($device->school_id, fn ($q) => $q->where('school_id', $device->school_id));

        $totalPlots = (clone $baseQuery)
            ->where('device_id', $device->id)
            ->when($validSlot !== null, fn ($q) => $q->where('media_slot', $validSlot))
            ->count();

        $resolvedSchedule = $activeSchedule
            ?? app(ScheduleContextResolver::class)->findActiveNowForDevice($device->id, $device->school_id);

        if ($resolvedSchedule) {
            $sessionMedia = (clone $baseQuery)
                ->where('activity_schedule_id', $resolvedSchedule->id)
                ->where(fn ($q) => $q->where('device_id', $device->id)->orWhereNull('device_id'))
                ->when($validSlot !== null, function ($q) use ($validSlot): void {
                    $q->where('media_slot', $validSlot);
                })
                ->latest()
                ->first();

            if ($sessionMedia) {
                return [
                    'media' => $sessionMedia,
                    'total_plots' => $totalPlots,
                    'resolution_mode' => 'session',
                ];
            }
        }

        $cycleQuery = (clone $baseQuery)
            ->where('device_id', $device->id)
            ->whereNull('activity_schedule_id');

        if ($validSlot !== null) {
            $cycleQuery->where('media_slot', $validSlot);
        } else {
            $cycleQuery->orderByRaw('COALESCE(media_slot, 99) ASC');
        }

        $cycleMedia = $cycleQuery->latest()->first();

        if ($cycleMedia) {
            return [
                'media' => $cycleMedia,
                'total_plots' => $totalPlots,
                'resolution_mode' => 'device_cycle',
            ];
        }

        $legacyMedia = (clone $baseQuery)
            ->where('device_id', $device->id)
            ->when($validSlot !== null, fn ($q) => $q->where('media_slot', $validSlot))
            ->latest()
            ->first();

        return [
            'media' => $legacyMedia,
            'total_plots' => $totalPlots,
            'resolution_mode' => $legacyMedia ? 'device_latest' : null,
        ];
    }

    /**
     * Resolve active media summaries for all 3 physical drawer slots (Media 1, 2, 3) of a device.
     *
     * @return array<int, array{slot: int, label: string, media: Media|null, resolution_mode: string|null, total_plots: int}>
     */
    public function resolveSlotContextsForDevice(Device $device, ?ActivitySchedule $activeSchedule = null): array
    {
        $resolvedSchedule = $activeSchedule
            ?? app(ScheduleContextResolver::class)->findActiveNowForDevice($device->id, $device->school_id);

        $slots = [];
        foreach ([1, 2, 3] as $slotNum) {
            $resolved = $this->resolveActiveMediaForDevice($device, $resolvedSchedule, $slotNum);
            $slots[$slotNum] = [
                'slot' => $slotNum,
                'label' => "Media {$slotNum}",
                'media' => $resolved['media'],
                'resolution_mode' => $resolved['resolution_mode'],
                'total_plots' => $resolved['total_plots'],
            ];
        }

        return $slots;
    }

    /**
     * Resolve the active planting media plot for a device and evaluate its crop suitability live.
     *
     * @return array{media: Media|null, total_plots: int, evaluations: array<int, array{tanaman: string, kondisi: string, status?: string, sumber_acuan?: string}>, resolution_mode: string|null}
     */
    public function resolveForDevice(
        Device $device,
        ?TelemetryReading $latestReading = null,
        ?ActivitySchedule $activeSchedule = null,
        ?int $slot = null
    ): array {
        $resolved = $this->resolveActiveMediaForDevice($device, $activeSchedule, $slot);
        $media = $resolved['media'];

        $evaluations = $media ? $this->evaluateMedia($media, $latestReading) : [];

        return [
            'media' => $media,
            'total_plots' => $resolved['total_plots'],
            'evaluations' => $evaluations,
            'resolution_mode' => $resolved['resolution_mode'],
        ];
    }

    /**
     * Calculate HST (Hari Setelah Tanam) and progress toward harvest from planted_at and CropType->growing_days.
     *
     * @return array{hst: int, growing_days: int|null, progress_percent: int|null, remaining_days: int|null, is_harvest_ready: bool}|null
     */
    public function resolveGrowthProgress(Media $media, ?int $schoolId = null): ?array
    {
        if (! $media->planted_at) {
            return null;
        }

        $hst = max(0, (int) $media->planted_at->startOfDay()->diffInDays(now()->startOfDay(), false));
        $growingDays = $media->cropType?->growing_days;

        if (! $growingDays) {
            $primaryPlant = is_array($media->plants) && ! empty($media->plants) ? trim((string) $media->plants[0]) : '';
            if ($primaryPlant !== '') {
                $cropMap = $this->resolveCropMap($schoolId ?? $media->school_id);
                $matched = $this->matchCrop($primaryPlant, $cropMap);
                $growingDays = $matched?->growing_days;
            }
        }

        if (! $growingDays || $growingDays <= 0) {
            return [
                'hst' => $hst,
                'growing_days' => null,
                'progress_percent' => null,
                'remaining_days' => null,
                'is_harvest_ready' => false,
            ];
        }

        return [
            'hst' => $hst,
            'growing_days' => (int) $growingDays,
            'progress_percent' => min(100, (int) round(($hst / $growingDays) * 100)),
            'remaining_days' => max(0, (int) $growingDays - $hst),
            'is_harvest_ready' => $hst >= $growingDays,
        ];
    }

    /**
     * Evaluate agronomic compatibility between a CropType's biological needs and a SoilType's baseline traits.
     *
     * @return array{status: string, label: string, notes: array<int, string>}|null
     */
    public function evaluateSubstrateCompatibility(?CropType $crop, ?SoilType $soilType): ?array
    {
        if (! $crop || ! $soilType) {
            return null;
        }

        $cropPhMin = $crop->optimal_ph_min;
        $cropPhMax = $crop->optimal_ph_max;
        $cropMoistMin = $crop->optimal_moisture_min;
        $cropMoistMax = $crop->optimal_moisture_max;

        $notes = [];
        $issues = 0;

        if ($cropPhMin !== null && $cropPhMax !== null && $soilType->ideal_ph_min !== null && $soilType->ideal_ph_max !== null) {
            if ((float) $soilType->ideal_ph_max < (float) $cropPhMin) {
                $issues++;
                $notes[] = "pH substrat cenderung lebih asam ({$soilType->ideal_ph_min}–{$soilType->ideal_ph_max}) dari kebutuhan {$crop->name} ({$cropPhMin}–{$cropPhMax}); pertimbangkan pengapuran/dolomit.";
            } elseif ((float) $soilType->ideal_ph_min > (float) $cropPhMax) {
                $issues++;
                $notes[] = "pH substrat cenderung lebih basa ({$soilType->ideal_ph_min}–{$soilType->ideal_ph_max}) dari kebutuhan {$crop->name} ({$cropPhMin}–{$cropPhMax}); pantau ketersediaan hara mikro.";
            } else {
                $notes[] = "Rentang pH substrat ({$soilType->ideal_ph_min}–{$soilType->ideal_ph_max}) selaras dengan target {$crop->name} ({$cropPhMin}–{$cropPhMax}).";
            }
        }

        if ($cropMoistMin !== null && $cropMoistMax !== null && $soilType->ideal_moisture_min !== null && $soilType->ideal_moisture_max !== null) {
            if ((float) $soilType->ideal_moisture_max < (float) $cropMoistMin) {
                $issues++;
                $notes[] = "Daya ikat air substrat ({$soilType->ideal_moisture_min}–{$soilType->ideal_moisture_max}%) lebih kering dari kebutuhan {$crop->name} ({$cropMoistMin}–{$cropMoistMax}%); tingkatkan frekuensi penyiraman.";
            } elseif ((float) $soilType->ideal_moisture_min > (float) $cropMoistMax) {
                $issues++;
                $notes[] = "Substrat menahan air tinggi ({$soilType->ideal_moisture_min}–{$soilType->ideal_moisture_max}%) dibanding target {$crop->name} ({$cropMoistMin}–{$cropMoistMax}%); jaga drainase agar akar tidak busuk.";
            }
        }

        $status = $issues === 0 ? 'match' : ($issues === 1 ? 'adjust' : 'mismatch');
        $label = match ($status) {
            'match' => 'Substrat Cocok',
            'adjust' => 'Perlu Penyesuaian Rawat',
            default => 'Kurang Sesuai (Eksperimen)',
        };

        return [
            'status' => $status,
            'label' => $label,
            'notes' => $notes,
        ];
    }
}
