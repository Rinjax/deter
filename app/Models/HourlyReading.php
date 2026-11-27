<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\HourlyReadingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One device's readings rolled up for one hour. Kept forever.
 *
 * Primary key is (device_id, hour), so the model declares no single key.
 *
 * @property int $device_id
 * @property CarbonImmutable $hour
 * @property int $reading_count
 * @property float|null $temperature_celsius_min
 * @property float|null $temperature_celsius_avg
 * @property float|null $temperature_celsius_max
 * @property float|null $humidity_percent_avg
 * @property float|null $wind_speed_ms_avg
 * @property float|null $wind_gust_ms_max
 * @property int|null $wind_direction_deg_avg
 */
#[Table(key: false, incrementing: false, timestamps: false)]
#[Fillable([
    'device_id',
    'hour',
    'reading_count',
    'temperature_celsius_min',
    'temperature_celsius_avg',
    'temperature_celsius_max',
    'humidity_percent_avg',
    'wind_speed_ms_avg',
    'wind_gust_ms_max',
    'wind_direction_deg_avg',
])]
class HourlyReading extends Model
{
    /** @use HasFactory<HourlyReadingFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'hour' => 'datetime',
            'reading_count' => 'integer',
            'temperature_celsius_min' => 'float',
            'temperature_celsius_avg' => 'float',
            'temperature_celsius_max' => 'float',
            'humidity_percent_avg' => 'float',
            'wind_speed_ms_avg' => 'float',
            'wind_gust_ms_max' => 'float',
            'wind_direction_deg_avg' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Device, $this>
     */
    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }
}
