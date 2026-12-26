<?php

namespace App\Enums;

enum IntegrationState: string
{
    case Connected = 'connected';
    case Disconnected = 'disconnected';
    case NotConfigured = 'not_configured';
    case Unavailable = 'unavailable';
}
