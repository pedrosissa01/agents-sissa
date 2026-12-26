<?php

namespace App\Enums;

enum DeliveryStatus: string
{
    case Pending = 'pending';
    case Claimed = 'claimed';
    case Replied = 'replied';
    case Dismissed = 'dismissed';
}
