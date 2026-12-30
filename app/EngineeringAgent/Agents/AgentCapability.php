<?php

declare(strict_types=1);

namespace App\EngineeringAgent\Agents;

enum AgentCapability: string
{
    case TASK_READ = 'task.read';
    case TASK_REPORT = 'task.report';
    case CONTEXT_SEARCH = 'context.search';
    case CODE_ANALYZE = 'code.analyze';
    case CODE_PROPOSE = 'code.propose';
    case TEST_RUN = 'test.run';
    case REVIEW_INDEPENDENT = 'review.independent';
    case GITHUB_READ = 'github.read';
    case GITHUB_PULL_REQUEST = 'github.pull_request';
}
