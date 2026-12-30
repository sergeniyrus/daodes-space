<?php

declare(strict_types=1);

namespace App\EngineeringAgent\Agents;

enum AgentProvider: string
{
    case LOCAL_MODEL = 'local_model';
    case CHATGPT = 'chatgpt';
    case EXTERNAL_AI = 'external_ai';
    case HUMAN = 'human';
    case AUTOMATION = 'automation';
}
