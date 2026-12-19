<?php

declare(strict_types=1);

namespace App\Domain\Activity\Route\Picker;

use App\Domain\Activity\ActivityId;
use App\Infrastructure\ValueObject\Collection;

/**
 * @extends Collection<RouteCandidate>
 */
final class RouteCandidates extends Collection
{
    public function getItemClassName(): string
    {
        return RouteCandidate::class;
    }

    public function findByKey(ActivityId $key): ?RouteCandidate
    {
        return $this->find(static fn (RouteCandidate $candidate): bool => (string) $candidate->getKey() === (string) $key);
    }
}
