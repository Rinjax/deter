<?php

namespace App\Support;

use App\Enums\WeatherWarningEnum;

/**
 * Text colour for a temperature: blues for cold, reds for hot, and the normal text colour
 * for mild weather in between. The ends match the freezing and extreme heat warnings.
 */
final class TemperatureColour
{
    private const COLD_BELOW_CELSIUS = 10.0;

    private const WARM_FROM_CELSIUS = 20.0;

    /**
     * Tailwind classes for light and dark mode. A missing value gets the normal text colour.
     */
    public static function classes(?float $celsius): string
    {
        return match (true) {
            $celsius === null => 'text-zinc-800 dark:text-white',
            $celsius <= WeatherWarningEnum::FREEZING_CELSIUS => 'text-blue-600 dark:text-blue-400',
            $celsius < self::COLD_BELOW_CELSIUS => 'text-sky-600 dark:text-sky-300',
            $celsius < self::WARM_FROM_CELSIUS => 'text-zinc-800 dark:text-white',
            $celsius < WeatherWarningEnum::EXTREME_HEAT_CELSIUS => 'text-orange-600 dark:text-orange-400',
            default => 'text-red-600 dark:text-red-500',
        };
    }
}
