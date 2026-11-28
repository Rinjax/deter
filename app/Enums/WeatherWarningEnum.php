<?php

namespace App\Enums;

/**
 * Weather bad enough to flag on the dashboard. Unlike WeatherConditionEnum, a device can
 * have more than one at once, e.g. freezing and high wind.
 */
enum WeatherWarningEnum: string
{
    case HighWind = 'high_wind';
    case Freezing = 'freezing';
    case ExtremeHeat = 'extreme_heat';

    /** Gale-force gusts (Beaufort 8), the same as WeatherConditionEnum::Stormy. */
    public const HIGH_WIND_GUST_MS = 17.2;

    public const FREEZING_CELSIUS = 0.0;

    public const EXTREME_HEAT_CELSIUS = 30.0;

    /**
     * The warnings for the worst values a device sent. A missing value never warns, so a
     * station without a gust sensor never gets a high wind warning.
     *
     * @return list<self>
     */
    public static function fromWorstValues(?float $highestGust, ?float $lowestTemperature, ?float $highestTemperature): array
    {
        return array_values(array_filter([
            $highestGust !== null && $highestGust >= self::HIGH_WIND_GUST_MS ? self::HighWind : null,
            $lowestTemperature !== null && $lowestTemperature <= self::FREEZING_CELSIUS ? self::Freezing : null,
            $highestTemperature !== null && $highestTemperature >= self::EXTREME_HEAT_CELSIUS ? self::ExtremeHeat : null,
        ]));
    }

    public function label(): string
    {
        return match ($this) {
            self::HighWind => __('High wind'),
            self::Freezing => __('Freezing'),
            self::ExtremeHeat => __('Extreme heat'),
        };
    }

    /**
     * A Lucide icon name, for flux:icon.
     */
    public function icon(): string
    {
        return match ($this) {
            self::HighWind => 'wind',
            self::Freezing => 'snowflake',
            self::ExtremeHeat => 'thermometer-sun',
        };
    }

    public function colour(): string
    {
        return match ($this) {
            self::HighWind => 'text-sky-500',
            self::Freezing => 'text-cyan-400',
            self::ExtremeHeat => 'text-red-500',
        };
    }
}
