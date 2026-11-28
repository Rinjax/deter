<?php

namespace App\Enums;

enum AlertStatusEnum: string
{
    case Open = 'open';
    case Resolved = 'resolved';
}
