<?php

namespace App\Models;

use App\Enums\AlertStatusEnum;
use App\Enums\ErrorSeverityEnum;
use Carbon\CarbonImmutable;
use Database\Factories\AlertFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A failing check, from its first failure until it passes enough times in a row to resolve.
 *
 * @property int $id
 * @property int|null $device_id
 * @property string $check_name
 * @property ErrorSeverityEnum $severity
 * @property AlertStatusEnum $status
 * @property string|null $open_key
 * @property CarbonImmutable $opened_at
 * @property CarbonImmutable $last_failed_at
 * @property CarbonImmutable $last_evaluated_at
 * @property int $failure_count
 * @property int $consecutive_passes
 * @property float|null $measured_value
 * @property float|null $threshold
 * @property CarbonImmutable|null $resolved_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable([
    'device_id',
    'check_name',
    'severity',
    'status',
    'open_key',
    'opened_at',
    'last_failed_at',
    'last_evaluated_at',
    'failure_count',
    'consecutive_passes',
    'measured_value',
    'threshold',
    'resolved_at',
])]
class Alert extends Model
{
    /** @use HasFactory<AlertFactory> */
    use HasFactory;

    /**
     * To the millisecond, like the listener's received time, so two messages received in
     * the same second are told apart (see ApplyCheckOutcomes).
     *
     * @var string
     */
    protected $dateFormat = 'Y-m-d H:i:s.v';

    /**
     * The value of open_key while an alert is open. System alerts use "system" in place of a device.
     */
    public static function openKey(?int $deviceId, string $checkName): string
    {
        return ($deviceId ?? 'system').":{$checkName}";
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'severity' => ErrorSeverityEnum::class,
            'status' => AlertStatusEnum::class,
            'opened_at' => 'datetime',
            'last_failed_at' => 'datetime',
            'last_evaluated_at' => 'datetime',
            'failure_count' => 'integer',
            'consecutive_passes' => 'integer',
            'measured_value' => 'float',
            'threshold' => 'float',
            'resolved_at' => 'datetime',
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
