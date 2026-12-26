<?php

namespace App\Enums;

enum AgentStatus: string
{
    case Available = 'available';
    case Working = 'working';
    case Planning = 'planning';
    case WaitingAgent = 'waiting_agent';
    case WaitingApproval = 'waiting_approval';
    case Paused = 'paused';
    case Offline = 'offline';
    case Error = 'error';
    case RateLimited = 'rate_limited';
}
