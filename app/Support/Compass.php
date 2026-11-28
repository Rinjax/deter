<?php

namespace App\Support;

final class Compass
{
    private const POINTS = ['N', 'NNE', 'NE', 'ENE', 'E', 'ESE', 'SE', 'SSE', 'S', 'SSW', 'SW', 'WSW', 'W', 'WNW', 'NW', 'NNW'];

    /**
     * The nearest of the 16 compass points to a bearing, e.g. 225 → "SW".
     */
    public static function point(int $degrees): string
    {
        return self::POINTS[(int) round(($degrees % 360) / 22.5) % 16];
    }
}
