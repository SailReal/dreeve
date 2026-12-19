<?php

declare(strict_types=1);

namespace App\Tests\Domain\Activity\Route\Picker;

use App\Domain\Activity\ActivityId;
use App\Domain\Activity\Route\Picker\RouteCandidate;
use App\Domain\Activity\Route\RouteGeography;
use App\Domain\Activity\SportType\SportType;
use App\Infrastructure\Measurement\Length\Kilometer;
use App\Infrastructure\Measurement\Length\Meter;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;

final class RouteCandidateBuilder
{
    private ActivityId $key;
    private Kilometer $distance;
    private Meter $elevation;
    private int $movingTimeInSeconds = 3600;
    private SerializableDateTime $lastActivityOn;

    private function __construct()
    {
        $this->key = ActivityId::fromUnprefixed('test');
        $this->distance = Kilometer::from(50);
        $this->elevation = Meter::from(500);
        $this->lastActivityOn = SerializableDateTime::fromString('2023-10-01');
    }

    public static function fromDefaults(): self
    {
        return new self();
    }

    public function build(): RouteCandidate
    {
        return RouteCandidate::fromState(
            key: $this->key,
            mostRecentActivityId: $this->key,
            name: (string) $this->key,
            sportType: SportType::RIDE,
            distance: $this->distance,
            elevation: $this->elevation,
            movingTimeInSeconds: $this->movingTimeInSeconds,
            numberOfActivities: 1,
            lastActivityOn: $this->lastActivityOn,
            routeGeography: RouteGeography::create([]),
        );
    }

    public function withKey(string $unprefixedKey): self
    {
        $this->key = ActivityId::fromUnprefixed($unprefixedKey);

        return $this;
    }

    public function withDistance(float $distanceInKm): self
    {
        $this->distance = Kilometer::from($distanceInKm);

        return $this;
    }

    public function withElevation(float $elevationInMeter): self
    {
        $this->elevation = Meter::from($elevationInMeter);

        return $this;
    }

    public function withMovingTimeInSeconds(int $movingTimeInSeconds): self
    {
        $this->movingTimeInSeconds = $movingTimeInSeconds;

        return $this;
    }

    public function withLastActivityOn(string $date): self
    {
        $this->lastActivityOn = SerializableDateTime::fromString($date);

        return $this;
    }
}
