<?php

declare(strict_types=1);

namespace App\Domain\Activity\Route\Picker;

use App\Domain\Activity\ActivityId;
use App\Domain\Activity\Route\RouteGeography;
use App\Domain\Activity\SportType\SportType;
use App\Infrastructure\Measurement\Length\Kilometer;
use App\Infrastructure\Measurement\Length\Meter;
use App\Infrastructure\Time\Format\ProvideTimeFormats;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;

/**
 * A route that has been ridden at least once. Repeated rides of the same route
 * are bundled into a single candidate.
 */
final readonly class RouteCandidate
{
    use ProvideTimeFormats;

    private function __construct(
        private ActivityId $key,
        private ActivityId $mostRecentActivityId,
        private string $name,
        private SportType $sportType,
        private Kilometer $distance,
        private Meter $elevation,
        private int $movingTimeInSeconds,
        private int $numberOfActivities,
        private SerializableDateTime $lastActivityOn,
        private RouteGeography $routeGeography,
    ) {
    }

    public static function fromState(
        ActivityId $key,
        ActivityId $mostRecentActivityId,
        string $name,
        SportType $sportType,
        Kilometer $distance,
        Meter $elevation,
        int $movingTimeInSeconds,
        int $numberOfActivities,
        SerializableDateTime $lastActivityOn,
        RouteGeography $routeGeography,
    ): self {
        return new self(
            key: $key,
            mostRecentActivityId: $mostRecentActivityId,
            name: $name,
            sportType: $sportType,
            distance: $distance,
            elevation: $elevation,
            movingTimeInSeconds: $movingTimeInSeconds,
            numberOfActivities: $numberOfActivities,
            lastActivityOn: $lastActivityOn,
            routeGeography: $routeGeography,
        );
    }

    /**
     * The oldest activity on this route. It doesn't change when the route is ridden again,
     * so decisions stored against it survive new imports.
     */
    public function getKey(): ActivityId
    {
        return $this->key;
    }

    public function getMostRecentActivityId(): ActivityId
    {
        return $this->mostRecentActivityId;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getSportType(): SportType
    {
        return $this->sportType;
    }

    /**
     * Median over all activities on this route.
     */
    public function getDistance(): Kilometer
    {
        return $this->distance;
    }

    /**
     * Median over all activities on this route.
     */
    public function getElevation(): Meter
    {
        return $this->elevation;
    }

    /**
     * Median over all activities on this route.
     */
    public function getMovingTimeInSeconds(): int
    {
        return $this->movingTimeInSeconds;
    }

    public function getMovingTimeFormatted(): string
    {
        return $this->formatDurationAsHumanString($this->movingTimeInSeconds);
    }

    public function getNumberOfActivities(): int
    {
        return $this->numberOfActivities;
    }

    public function getLastActivityOn(): SerializableDateTime
    {
        return $this->lastActivityOn;
    }

    public function getStartingPoint(): ?string
    {
        return $this->routeGeography->getStartingPointCity() ?? $this->routeGeography->getStartingPointState();
    }

    public function getStartingPointCountryCode(): ?string
    {
        return $this->routeGeography->getStartingPointCountryCode();
    }
}
