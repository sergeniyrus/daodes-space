<?php

declare(strict_types=1);

namespace App\EngineeringAgent\Contracts;

enum DapMessageType: string
{
    case TASK = 'task';
    case ACK = 'ack';
    case PROGRESS = 'progress';
    case RESULT = 'result';
    case PROPOSAL = 'proposal';
    case REVIEW = 'review';
    case BLOCKER = 'blocker';
    case APPROVAL_REQUEST = 'approval_request';
    case DAILY_REPORT = 'daily_report';
}
