<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\DeviceHealthReportFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A health telemetry report (battery, signal, firmware, uptime).
 *
 * Primary key is (device_id, reported_at), so the model declares no single key.
 *
 * @property int $device_id
 * @property CarbonImmutable $reported_at
 * @property CarbonImmutable $received_at
 * @property int|null $battery_percent
 * @property int|null $rssi_dbm
 * @property string|null $firmware
 * @property int|null $uptime_seconds
 */
#[Table(key: false, incrementing: false, timestamps: false)]
#[Fillable([
    'device_id',
    'reported_at',
    'received_at',
    'battery_percent',
    'rssi_dbm',
    'firmware',
    'uptime_seconds',
])]
class DeviceHealthReport extends Model
{
    /** @use HasFactory<DeviceHealthReportFactory> */
    use HasFactory, MassPrunable;

    /**
     * How many days of health history are kept.
     */
    public const RETENTION_DAYS = 30;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'reported_at' => 'datetime',
            'received_at' => 'datetime',
            'battery_percent' => 'integer',
            'rssi_dbm' => 'integer',
            'uptime_seconds' => 'integer',
        ];
    }

    /**
     * Get the prunable model query.
     *
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::query()->where('reported_at', '<', now()->subDays(self::RETENTION_DAYS));
    }

    /**
     * @return BelongsTo<Device, $this>
     */
    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }
}
