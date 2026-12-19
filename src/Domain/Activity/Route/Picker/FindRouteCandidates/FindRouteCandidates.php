<?php

declare(strict_types=1);

namespace App\Domain\Activity\Route\Picker\FindRouteCandidates;

use App\Domain\Activity\ActivityType;
use App\Infrastructure\CQRS\Query\Query;

/**
 * @implements Query<\App\Domain\Activity\Route\Picker\FindRouteCandidates\FindRouteCandidatesResponse>
 */
final readonly class FindRouteCandidates implements Query
{
    public function __construct(
        private ActivityType $activityType,
    ) {
    }

    public function getActivityType(): ActivityType
    {
        return $this->activityType;
    }
}
