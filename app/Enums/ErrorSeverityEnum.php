<?php

namespace App\Enums;

enum ErrorSeverityEnum: string
{
    case Warning = 'warning';
    case Error = 'error';
    case Critical = 'critical';
}
