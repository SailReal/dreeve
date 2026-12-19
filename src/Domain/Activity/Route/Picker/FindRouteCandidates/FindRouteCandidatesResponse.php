<?php

declare(strict_types=1);

namespace App\Domain\Activity\Route\Picker\FindRouteCandidates;

use App\Domain\Activity\Route\Picker\RouteCandidates;
use App\Infrastructure\CQRS\Query\Response;

final readonly class FindRouteCandidatesResponse implements Response
{
    public function __construct(
        private RouteCandidates $routeCandidates,
    ) {
    }

    public function getRouteCandidates(): RouteCandidates
    {
        return $this->routeCandidates;
    }
}
