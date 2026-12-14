<?php

namespace App\Models;

use App\Services\Hardware\DeviceAvailabilityResolver;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Device extends Model
{
    use HasFactory;

    protected $fillable = [
        'school_id',
        'code',
        'name',
        'bench_location',
        'ip_address',
        'mac_address',
        'firmware_version',
        'protocol',
        'status',
        'battery_percent',
        'rssi_signal',
        'relays_state',
        'drawer_switch_modes',
        'calibration_offsets',
        'connection_type',
        'connection_config',
        'installation_date',
        'note',
        'is_active',
        'active_media_slot',
        'last_seen_at',
    ];

    protected $hidden = [
        'kiosk_token',
    ];

    protected function casts(): array
    {
        return [
            'connection_config' => 'array',
            'relays_state' => 'array',
            'drawer_switch_modes' => 'array',
            'calibration_offsets' => 'array',
            'battery_percent' => 'integer',
            'rssi_signal' => 'integer',
            'installation_date' => 'date',
            'is_active' => 'boolean',
            'active_media_slot' => 'integer',
            'last_seen_at' => 'datetime',
        ];
    }

    public function getDrawerSwitchMode(int $slot): string
    {
        $modes = (array) ($this->drawer_switch_modes ?? []);
        $mode = $modes[(string) $slot] ?? $modes[$slot] ?? 'auto';

        return in_array($mode, ['auto', 'manual', 'off'], true) ? $mode : 'auto';
    }

    protected static function booted(): void
    {
        static::creating(function (Device $device) {
            if (empty($device->school_id)) {
                $userSchoolId = auth()->user()?->effectiveSchoolId();
                if (! empty($userSchoolId) && ! auth()->user()?->isSuperuser()) {
                    $device->school_id = $userSchoolId;
                }
            }
        });
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function apiKeys(): HasMany
    {
        return $this->hasMany(DeviceApiKey::class);
    }

    public function activeApiKey(): HasOne
    {
        return $this->hasOne(DeviceApiKey::class)->whereNull('revoked_at')->latestOfMany();
    }

    public function telemetryReadings(): HasMany
    {
        return $this->hasMany(TelemetryReading::class);
    }

    public function thresholds(): HasMany
    {
        return $this->hasMany(SensorThreshold::class);
    }

    public function calibrationProfiles(): HasMany
    {
        return $this->hasMany(SensorCalibrationProfile::class);
    }

    public function irrigationSchedules(): HasMany
    {
        return $this->hasMany(IrrigationSchedule::class);
    }

    public function irrigationLogs(): HasMany
    {
        return $this->hasMany(IrrigationLog::class);
    }

    public function latestReading(): HasOne
    {
        return $this->hasOne(TelemetryReading::class)->latestOfMany('recorded_at');
    }

    public function trainerKitInventory(): HasOne
    {
        return $this->hasOne(TrainerKitInventory::class);
    }

    public function media(): HasMany
    {
        return $this->hasMany(Media::class);
    }

    public function latestMedia(): HasOne
    {
        return $this->hasOne(Media::class)->latestOfMany();
    }

    public function activeMedia(): HasMany
    {
        return $this->hasMany(Media::class)
            ->where('status', 'active')
            ->whereIn('media_slot', [1, 2, 3])
            ->orderBy('media_slot');
    }

    /**
     * Get the currently active calibration profile for a given parameter at a point in time.
     */
    public function getActiveCalibrationProfile(string $parameter, ?CarbonInterface $at = null): ?SensorCalibrationProfile
    {
        $moment = $at ?? now();

        return $this->calibrationProfiles()
            ->where('parameter', $parameter)
            ->where('effective_from', '<=', $moment)
            ->where(function ($query) use ($moment) {
                $query->whereNull('effective_until')
                    ->orWhere('effective_until', '>', $moment);
            })
            ->latest('version')
            ->first();
    }

    /**
     * Compute real-time online status via the centralized availability resolver.
     */
    public function isOnline(?CarbonInterface $now = null): bool
    {
        return app(DeviceAvailabilityResolver::class)->isOnline($this, $now);
    }

    /**
     * Computed status attribute ('online', 'offline', 'maintenance').
     */
    public function getComputedStatusAttribute(): string
    {
        return app(DeviceAvailabilityResolver::class)->status($this);
    }

    /**
     * Ensure the device has a cryptographic kiosk display token and return it.
     */
    public function ensureKioskToken(): string
    {
        if (! empty($this->kiosk_token)) {
            return (string) $this->kiosk_token;
        }

        return $this->rotateKioskToken();
    }

    /**
     * Generate and persist a new cryptographic kiosk display token.
     */
    public function rotateKioskToken(): string
    {
        $token = bin2hex(random_bytes(24));
        $this->forceFill(['kiosk_token' => $token])->save();

        return $token;
    }
}
