<?php

declare(strict_types=1);

namespace App\Domain\Activity\Route\Picker;

final readonly class RouteCandidateRanker
{
    /**
     * Drops candidates that miss a target by more than the tolerance and orders the rest
     * closest match first. On a tie the route that hasn't been ridden for the longest
     * comes first, to keep some variety in the suggestions.
     */
    public function rank(RouteCandidates $candidates, RoutePickerCriteria $criteria): RouteCandidates
    {
        $deviations = [];
        $matching = [];
        foreach ($candidates as $candidate) {
            if (null === $deviation = $criteria->deviationFor($candidate)) {
                continue;
            }
            $deviations[(string) $candidate->getKey()] = $deviation;
            $matching[] = $candidate;
        }

        usort($matching, static fn (RouteCandidate $a, RouteCandidate $b): int => [
            round($deviations[(string) $a->getKey()], 4),
            $a->getLastActivityOn()->getTimestamp(),
            (string) $a->getKey(),
        ] <=> [
            round($deviations[(string) $b->getKey()], 4),
            $b->getLastActivityOn()->getTimestamp(),
            (string) $b->getKey(),
        ]);

        return RouteCandidates::fromArray($matching);
    }
}
