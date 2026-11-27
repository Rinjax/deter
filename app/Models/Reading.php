<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\ReadingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A raw per-minute weather reading.
 *
 * The table's primary key is (device_id, recorded_at), which Eloquent cannot
 * represent, so the model declares no key. Bulk writes should use
 * insertOrIgnore(), which also drops QoS 1 duplicates.
 *
 * @property int $device_id
 * @property CarbonImmutable $recorded_at
 * @property CarbonImmutable $received_at
 * @property float|null $temperature_celsius
 * @property float|null $humidity_percent
 * @property float|null $wind_speed_ms
 * @property float|null $wind_gust_ms
 * @property int|null $wind_direction_deg
 */
#[Table(key: false, incrementing: false, timestamps: false)]
#[Fillable([
    'device_id',
    'recorded_at',
    'received_at',
    'temperature_celsius',
    'humidity_percent',
    'wind_speed_ms',
    'wind_gust_ms',
    'wind_direction_deg',
])]
class Reading extends Model
{
    /** @use HasFactory<ReadingFactory> */
    use HasFactory, MassPrunable;

    /**
     * How many days of raw readings are kept. Older rows live on only in hourly_readings.
     */
    public const RETENTION_DAYS = 7;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'recorded_at' => 'datetime',
            'received_at' => 'datetime',
            'temperature_celsius' => 'float',
            'humidity_percent' => 'float',
            'wind_speed_ms' => 'float',
            'wind_gust_ms' => 'float',
            'wind_direction_deg' => 'integer',
        ];
    }

    /**
     * Get the prunable model query.
     *
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::query()->where('recorded_at', '<', now()->subDays(self::RETENTION_DAYS));
    }

    /**
     * @return BelongsTo<Device, $this>
     */
    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }
}
