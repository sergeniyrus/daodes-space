<?php

declare(strict_types=1);

namespace App\EngineeringAgent\Tasks;

enum EngineeringTaskStatus: string
{
    case DRAFT = 'DRAFT';
    case READY = 'READY';
    case ASSIGNED = 'ASSIGNED';
    case ACK = 'ACK';
    case RUNNING = 'RUNNING';
    case AUTHOR_PASS = 'AUTHOR_PASS';
    case ACCEPTED = 'ACCEPTED';
    case HOLD = 'HOLD';
    case FAIL = 'FAIL';
    case CANCELLED = 'CANCELLED';
}
