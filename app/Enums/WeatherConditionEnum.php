<?php

namespace App\Enums;

use App\Models\Reading;

/**
 * A rough description of the weather, worked out from one reading.
 *
 * Devices only measure temperature, humidity and wind, so this is a guess from
 * thresholds, not an observed condition (there is no rain or cloud sensor).
 */
enum WeatherConditionEnum: string
{
    case Stormy = 'stormy';
    case Windy = 'windy';
    case Freezing = 'freezing';
    case Misty = 'misty';
    case Hot = 'hot';
    case Cold = 'cold';
    case Mild = 'mild';

    /** Gale-force gusts (Beaufort 8). */
    private const STORMY_GUST_MS = 17.2;

    /** A strong breeze (Beaufort 6). */
    private const WINDY_SPEED_MS = 10.8;

    private const FREEZING_CELSIUS = 0.0;

    private const MISTY_HUMIDITY_PERCENT = 95.0;

    private const HOT_CELSIUS = 25.0;

    private const COLD_CELSIUS = 8.0;

    /**
     * The first rule that matches wins, so wind outranks temperature, and temperature outranks humidity.
     * A missing value never matches its rule.
     */
    public static function fromReading(Reading $reading): self
    {
        $temperature = $reading->temperature_celsius;

        return match (true) {
            $reading->wind_gust_ms !== null && $reading->wind_gust_ms >= self::STORMY_GUST_MS => self::Stormy,
            $reading->wind_speed_ms !== null && $reading->wind_speed_ms >= self::WINDY_SPEED_MS => self::Windy,
            $temperature !== null && $temperature <= self::FREEZING_CELSIUS => self::Freezing,
            $reading->humidity_percent !== null && $reading->humidity_percent >= self::MISTY_HUMIDITY_PERCENT => self::Misty,
            $temperature !== null && $temperature >= self::HOT_CELSIUS => self::Hot,
            $temperature !== null && $temperature < self::COLD_CELSIUS => self::Cold,
            default => self::Mild,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Stormy => __('Stormy'),
            self::Windy => __('Windy'),
            self::Freezing => __('Freezing'),
            self::Misty => __('Misty'),
            self::Hot => __('Hot'),
            self::Cold => __('Cold'),
            self::Mild => __('Mild'),
        };
    }

    /**
     * A Lucide icon name, for flux:icon.
     */
    public function icon(): string
    {
        return match ($this) {
            self::Stormy => 'cloud-lightning',
            self::Windy => 'wind',
            self::Freezing => 'snowflake',
            self::Misty => 'cloud-fog',
            self::Hot => 'thermometer-sun',
            self::Cold => 'thermometer-snowflake',
            self::Mild => 'cloud-sun',
        };
    }
}
