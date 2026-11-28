<?php

namespace App\Support;

use App\Enums\WeatherWarningEnum;

/**
 * Text colour for a wind speed or gust, from green for calm through yellow and orange to
 * red at gale force. The bands follow the Beaufort scale; red starts where the high wind
 * warning does.
 */
final class WindColour
{
    /** Beaufort 4, moderate breeze. */
    private const MODERATE_FROM_MS = 5.5;

    /** Beaufort 5, fresh breeze. */
    private const FRESH_FROM_MS = 8.0;

    /** Beaufort 6, strong breeze. */
    private const STRONG_FROM_MS = 10.8;

    /**
     * Tailwind classes for light and dark mode. A missing value gets the normal text colour.
     */
    public static function classes(?float $metresPerSecond): string
    {
        return match (true) {
            $metresPerSecond === null => 'text-zinc-800 dark:text-white',
            $metresPerSecond < self::MODERATE_FROM_MS => 'text-green-600 dark:text-green-400',
            $metresPerSecond < self::FRESH_FROM_MS => 'text-yellow-600 dark:text-yellow-300',
            $metresPerSecond < self::STRONG_FROM_MS => 'text-amber-600 dark:text-amber-400',
            $metresPerSecond < WeatherWarningEnum::HIGH_WIND_GUST_MS => 'text-orange-600 dark:text-orange-400',
            default => 'text-red-600 dark:text-red-500',
        };
    }
}
