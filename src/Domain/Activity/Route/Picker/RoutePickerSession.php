<?php

declare(strict_types=1);

namespace App\Domain\Activity\Route\Picker;

use App\Domain\Activity\ActivityId;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;

/**
 * The criteria and swipe decisions for picking a route for a single day.
 *
 * Once every matching route has been swiped, the shortlist is swiped again, round after
 * round, until a route gets a super like or only one is left. A like remembers the round
 * in which it was last given, so the routes still to reconsider are the ones with the
 * lowest round.
 */
final readonly class RoutePickerSession
{
    public const string DAY_FORMAT = 'Y-m-d';
    public const int MAX_UNDO_STEPS = 50;

    /**
     * @param array<string, RoutePickerDecision>                                              $decisions  keyed by route candidate key, in the order they were made
     * @param array<string, int>                                                              $likeRounds keyed by route candidate key, only for likes
     * @param list<list<array{key: string, decision: ?RoutePickerDecision, likeRound: ?int}>> $history    per swipe, the state it replaced for every key it changed
     */
    private function __construct(
        private SerializableDateTime $day,
        private ?RoutePickerCriteria $criteria,
        private array $decisions,
        private array $likeRounds,
        private array $history,
    ) {
    }

    public static function empty(SerializableDateTime $day): self
    {
        return new self(
            day: $day->startOfDay(),
            criteria: null,
            decisions: [],
            likeRounds: [],
            history: [],
        );
    }

    /**
     * @param array<string, RoutePickerDecision>                                              $decisions
     * @param array<string, int>                                                              $likeRounds
     * @param list<list<array{key: string, decision: ?RoutePickerDecision, likeRound: ?int}>> $history
     */
    public static function fromState(
        SerializableDateTime $day,
        ?RoutePickerCriteria $criteria,
        array $decisions,
        array $likeRounds = [],
        array $history = [],
    ): self {
        return new self(
            day: $day->startOfDay(),
            criteria: $criteria,
            decisions: $decisions,
            likeRounds: $likeRounds,
            history: $history,
        );
    }

    /**
     * @throws \InvalidArgumentException
     */
    public static function parseDay(string $day): SerializableDateTime
    {
        return SerializableDateTime::createFromFormat('!'.self::DAY_FORMAT, $day);
    }

    public function getDay(): SerializableDateTime
    {
        return $this->day;
    }

    public function getDayAsString(): string
    {
        return $this->day->format(self::DAY_FORMAT);
    }

    public function getCriteria(): ?RoutePickerCriteria
    {
        return $this->criteria;
    }

    public function withCriteria(RoutePickerCriteria $criteria): self
    {
        return new self(
            day: $this->day,
            criteria: $criteria,
            decisions: $this->decisions,
            likeRounds: $this->likeRounds,
            history: $this->history,
        );
    }

    /**
     * Passing null takes a route off the shortlist without skipping it. There's only one
     * route for the day, so a new super like turns the previous one back into a like.
     * Liking a route that's already liked keeps it for the next round.
     */
    public function decide(ActivityId $candidateKey, ?RoutePickerDecision $decision): self
    {
        $key = (string) $candidateKey;
        $decisions = $this->decisions;
        $likeRounds = $this->likeRounds;
        $changedKeys = [$key];

        unset($decisions[$key], $likeRounds[$key]);

        if (RoutePickerDecision::SUPER_LIKE === $decision) {
            foreach (array_keys($decisions, RoutePickerDecision::SUPER_LIKE, true) as $previousSuperLike) {
                $previousSuperLike = (string) $previousSuperLike;
                $decisions[$previousSuperLike] = RoutePickerDecision::LIKE;
                $likeRounds[$previousSuperLike] = $this->getCurrentRound();
                $changedKeys[] = $previousSuperLike;
            }
        }
        if (RoutePickerDecision::LIKE === $decision) {
            $likeRounds[$key] = RoutePickerDecision::LIKE === ($this->decisions[$key] ?? null)
                ? ($this->likeRounds[$key] ?? 1) + 1
                : $this->getCurrentRound();
        }
        if ($decision instanceof RoutePickerDecision) {
            $decisions[$key] = $decision;
        }

        $step = array_map(
            fn (string $changedKey): array => [
                'key' => $changedKey,
                'decision' => $this->decisions[$changedKey] ?? null,
                'likeRound' => $this->likeRounds[$changedKey] ?? null,
            ],
            $changedKeys,
        );

        return new self(
            day: $this->day,
            criteria: $this->criteria,
            decisions: $decisions,
            likeRounds: $likeRounds,
            history: array_slice([...$this->history, $step], -self::MAX_UNDO_STEPS),
        );
    }

    public function canUndo(): bool
    {
        return [] !== $this->history;
    }

    /**
     * Restores the state from before the most recent swipe.
     */
    public function undo(): self
    {
        $history = $this->history;
        $step = array_pop($history);
        if (null === $step) {
            return $this;
        }

        $decisions = $this->decisions;
        $likeRounds = $this->likeRounds;
        foreach ($step as ['key' => $key, 'decision' => $decision, 'likeRound' => $likeRound]) {
            unset($likeRounds[$key]);
            if (!$decision instanceof RoutePickerDecision) {
                unset($decisions[$key]);
                continue;
            }
            $decisions[$key] = $decision;
            if (null !== $likeRound) {
                $likeRounds[$key] = $likeRound;
            }
        }

        return new self(
            day: $this->day,
            criteria: $this->criteria,
            decisions: $decisions,
            likeRounds: $likeRounds,
            history: $history,
        );
    }

    public function withoutDecisions(): self
    {
        return new self(
            day: $this->day,
            criteria: $this->criteria,
            decisions: [],
            likeRounds: [],
            history: [],
        );
    }

    public function getDecisionFor(ActivityId $candidateKey): ?RoutePickerDecision
    {
        return $this->decisions[(string) $candidateKey] ?? null;
    }

    public function hasDecidedOn(ActivityId $candidateKey): bool
    {
        return $this->getDecisionFor($candidateKey) instanceof RoutePickerDecision;
    }

    public function getSuperLike(): ?ActivityId
    {
        $key = array_search(RoutePickerDecision::SUPER_LIKE, $this->decisions, true);

        return false === $key ? null : ActivityId::fromString((string) $key);
    }

    /**
     * @return list<ActivityId>
     */
    public function getLikes(): array
    {
        return array_map(
            static fn (int|string $key): ActivityId => ActivityId::fromString((string) $key),
            array_keys($this->decisions, RoutePickerDecision::LIKE, true),
        );
    }

    /**
     * The shortlisted routes that haven't been liked again in the current round yet.
     *
     * @return list<ActivityId>
     */
    public function getLikesToReconsider(): array
    {
        $likeRounds = $this->getLikeRoundsOfLikes();
        if ([] === $likeRounds) {
            return [];
        }

        $lowestRound = min($likeRounds);

        return array_map(
            static fn (int|string $key): ActivityId => ActivityId::fromString((string) $key),
            array_keys(array_filter($likeRounds, static fn (int $round): bool => $round === $lowestRound)),
        );
    }

    /**
     * The round a like given right now belongs to. Swiping through the routes is round 1,
     * every pass over the shortlist after that adds one.
     */
    public function getCurrentRound(): int
    {
        $likeRounds = $this->getLikeRoundsOfLikes();

        return [] === $likeRounds ? 1 : max($likeRounds);
    }

    /**
     * The round in which the shortlist is reconsidered next.
     */
    public function getReconsiderRound(): int
    {
        $likeRounds = $this->getLikeRoundsOfLikes();

        return ([] === $likeRounds ? 1 : min($likeRounds)) + 1;
    }

    /**
     * @return array<string, RoutePickerDecision>
     */
    public function getDecisions(): array
    {
        return $this->decisions;
    }

    /**
     * @return array<string, int>
     */
    public function getLikeRounds(): array
    {
        return $this->likeRounds;
    }

    /**
     * @return list<list<array{key: string, decision: ?RoutePickerDecision, likeRound: ?int}>>
     */
    public function getHistory(): array
    {
        return $this->history;
    }

    /**
     * @return array<string, int>
     */
    private function getLikeRoundsOfLikes(): array
    {
        $likeRounds = [];
        foreach (array_keys($this->decisions, RoutePickerDecision::LIKE, true) as $key) {
            $likeRounds[(string) $key] = $this->likeRounds[(string) $key] ?? 1;
        }

        return $likeRounds;
    }
}
