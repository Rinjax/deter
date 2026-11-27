<?php

namespace App\Models;

use App\Enums\ErrorSeverityEnum;
use Carbon\CarbonImmutable;
use Database\Factories\DeviceErrorFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A fault reported by a device.
 *
 * @property int $id
 * @property int $device_id
 * @property CarbonImmutable $occurred_at
 * @property CarbonImmutable $received_at
 * @property ErrorSeverityEnum $severity
 * @property string $code
 * @property string|null $sensor
 * @property string|null $message
 */
#[Table(timestamps: false)]
#[Fillable([
    'device_id',
    'occurred_at',
    'received_at',
    'severity',
    'code',
    'sensor',
    'message',
])]
class DeviceError extends Model
{
    /** @use HasFactory<DeviceErrorFactory> */
    use HasFactory, MassPrunable;

    /**
     * How many days of error history are kept.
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
            'occurred_at' => 'datetime',
            'received_at' => 'datetime',
            'severity' => ErrorSeverityEnum::class,
        ];
    }

    /**
     * Get the prunable model query.
     *
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::query()->where('occurred_at', '<', now()->subDays(self::RETENTION_DAYS));
    }

    /**
     * @return BelongsTo<Device, $this>
     */
    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }
}
