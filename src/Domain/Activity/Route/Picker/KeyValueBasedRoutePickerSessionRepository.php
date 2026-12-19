<?php

declare(strict_types=1);

namespace App\Domain\Activity\Route\Picker;

use App\Domain\Activity\ActivityId;
use App\Infrastructure\Exception\EntityNotFound;
use App\Infrastructure\KeyValue\Key;
use App\Infrastructure\KeyValue\KeyValue;
use App\Infrastructure\KeyValue\KeyValueStore;
use App\Infrastructure\KeyValue\Value;
use App\Infrastructure\Serialization\Json;
use App\Infrastructure\Time\Clock\Clock;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;

/**
 * Stored as a single value:
 * {"sessions": {"2024-01-01": {"criteria": {...}, "decisions": {"activity-1": "like"}}}, "lastCriteria": {...}}.
 */
final readonly class KeyValueBasedRoutePickerSessionRepository implements RoutePickerSessionRepository
{
    public function __construct(
        private KeyValueStore $keyValueStore,
        private Clock $clock,
    ) {
    }

    public function find(SerializableDateTime $day): RoutePickerSession
    {
        $session = RoutePickerSession::empty($day);
        $state = $this->load()['sessions'][$session->getDayAsString()] ?? null;
        if (!is_array($state)) {
            return $session;
        }

        $decisions = [];
        foreach (is_array($state['decisions'] ?? null) ? $state['decisions'] : [] as $candidateKey => $decision) {
            if (null === $key = $this->candidateKeyFromState($candidateKey)) {
                continue;
            }
            $decision = $this->decisionFromState($decision);
            if (!$decision instanceof RoutePickerDecision) {
                continue;
            }
            $decisions[$key] = $decision;
        }

        $likeRounds = [];
        foreach (is_array($state['likeRounds'] ?? null) ? $state['likeRounds'] : [] as $candidateKey => $likeRound) {
            if (null !== ($key = $this->candidateKeyFromState($candidateKey)) && is_int($likeRound)) {
                $likeRounds[$key] = $likeRound;
            }
        }

        $history = [];
        foreach (is_array($state['history'] ?? null) ? $state['history'] : [] as $step) {
            $changes = [];
            foreach (is_array($step) ? $step : [] as $change) {
                if (!is_array($change) || null === $key = $this->candidateKeyFromState($change['key'] ?? null)) {
                    continue;
                }
                $changes[] = [
                    'key' => $key,
                    'decision' => $this->decisionFromState($change['decision'] ?? null),
                    'likeRound' => is_int($change['likeRound'] ?? null) ? $change['likeRound'] : null,
                ];
            }
            if ([] !== $changes) {
                $history[] = $changes;
            }
        }

        return RoutePickerSession::fromState(
            day: $day,
            criteria: $this->criteriaFromState($state['criteria'] ?? null),
            decisions: $decisions,
            likeRounds: $likeRounds,
            history: $history,
        );
    }

    public function save(RoutePickerSession $session): void
    {
        $state = $this->load();
        $today = $this->clock->now()->format(RoutePickerSession::DAY_FORMAT);

        $sessions = array_filter(
            is_array($state['sessions'] ?? null) ? $state['sessions'] : [],
            static fn (int|string $day): bool => (string) $day >= $today,
            ARRAY_FILTER_USE_KEY,
        );
        $sessions[$session->getDayAsString()] = [
            'criteria' => $session->getCriteria(),
            'decisions' => array_map(
                static fn (RoutePickerDecision $decision): string => $decision->value,
                $session->getDecisions(),
            ),
            'likeRounds' => $session->getLikeRounds(),
            'history' => array_map(
                static fn (array $step): array => array_map(
                    static fn (array $change): array => [...$change, 'decision' => $change['decision']?->value],
                    $step,
                ),
                $session->getHistory(),
            ),
        ];
        ksort($sessions);

        $this->keyValueStore->save(KeyValue::fromState(
            key: Key::ROUTE_PICKER,
            value: Value::fromString(Json::encode([
                'sessions' => $sessions,
                'lastCriteria' => $session->getCriteria() ?? $state['lastCriteria'] ?? null,
            ])),
        ));
    }

    public function findMostRecentCriteria(): ?RoutePickerCriteria
    {
        return $this->criteriaFromState($this->load()['lastCriteria'] ?? null);
    }

    private function candidateKeyFromState(mixed $candidateKey): ?string
    {
        if (!is_string($candidateKey)) {
            return null;
        }

        try {
            return (string) ActivityId::fromString($candidateKey);
        } catch (\InvalidArgumentException) {
            return null;
        }
    }

    private function decisionFromState(mixed $decision): ?RoutePickerDecision
    {
        return is_string($decision) ? RoutePickerDecision::tryFrom($decision) : null;
    }

    private function criteriaFromState(mixed $state): ?RoutePickerCriteria
    {
        if (!is_array($state)) {
            return null;
        }

        try {
            return RoutePickerCriteria::fromArray($state);
        } catch (\InvalidArgumentException) {
            return null;
        }
    }

    /**
     * @return array<mixed>
     */
    private function load(): array
    {
        try {
            $state = Json::decode((string) $this->keyValueStore->find(Key::ROUTE_PICKER));
        } catch (EntityNotFound) {
            return [];
        }

        return is_array($state) ? $state : [];
    }
}
