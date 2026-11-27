<?php

namespace App\Models;

use App\Enums\DeviceStatusEnum;
use Carbon\CarbonImmutable;
use Database\Factories\DeviceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A provisioned weather station. `device_id` is its MQTT identity.
 *
 * @property int $id
 * @property string $device_id
 * @property string $name
 * @property float $latitude
 * @property float $longitude
 * @property int|null $elevation_meters
 * @property DeviceStatusEnum $status
 * @property string|null $status_session
 * @property CarbonImmutable|null $status_changed_at
 * @property CarbonImmutable|null $last_seen_at
 * @property int|null $battery_percent
 * @property int|null $rssi_dbm
 * @property string|null $firmware
 * @property int|null $uptime_seconds
 * @property CarbonImmutable|null $health_reported_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable([
    'device_id',
    'name',
    'latitude',
    'longitude',
    'elevation_meters',
    'status',
    'status_session',
    'status_changed_at',
    'last_seen_at',
    'battery_percent',
    'rssi_dbm',
    'firmware',
    'uptime_seconds',
    'health_reported_at',
])]
class Device extends Model
{
    /** @use HasFactory<DeviceFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'elevation_meters' => 'integer',
            'status' => DeviceStatusEnum::class,
            'status_changed_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'battery_percent' => 'integer',
            'rssi_dbm' => 'integer',
            'uptime_seconds' => 'integer',
            'health_reported_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<Reading, $this>
     */
    public function readings(): HasMany
    {
        return $this->hasMany(Reading::class);
    }

    /**
     * @return HasMany<HourlyReading, $this>
     */
    public function hourlyReadings(): HasMany
    {
        return $this->hasMany(HourlyReading::class);
    }

    /**
     * @return HasMany<DeviceHealthReport, $this>
     */
    public function healthReports(): HasMany
    {
        return $this->hasMany(DeviceHealthReport::class);
    }

    /**
     * @return HasMany<DeviceError, $this>
     */
    public function errors(): HasMany
    {
        return $this->hasMany(DeviceError::class);
    }
}
