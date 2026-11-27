<?php

namespace App\Enums;

/**
 * The device message types. Each value is the
 * last level of its topic: weather/v1/devices/{device_id}/{type}.
 */
enum MessageTypeEnum: string
{
    case Readings = 'readings';
    case Status = 'status';
    case Health = 'health';
    case Errors = 'errors';
}
