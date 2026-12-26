<?php

namespace App\Enums;

enum HealthState: string
{
    case Ok = 'ok';
    case Degraded = 'degraded';
    case Down = 'down';
}
