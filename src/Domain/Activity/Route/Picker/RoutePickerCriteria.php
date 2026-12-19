<?php

declare(strict_types=1);

namespace App\Domain\Activity\Route\Picker;

use App\Domain\Activity\ActivityType;
use App\Infrastructure\Measurement\Length\Kilometer;
use App\Infrastructure\Measurement\Length\Meter;

final readonly class RoutePickerCriteria implements \JsonSerializable
{
    public const int DEFAULT_TOLERANCE_IN_PERCENT = 20;
    public const int MIN_TOLERANCE_IN_PERCENT = 1;
    public const int MAX_TOLERANCE_IN_PERCENT = 100;

    private function __construct(
        private ActivityType $activityType,
        private ?Kilometer $distance,
        private ?Meter $elevation,
        private ?int $movingTimeInSeconds,
        private int $toleranceInPercent,
    ) {
        if (!$this->distance instanceof Kilometer && !$this->elevation instanceof Meter && null === $this->movingTimeInSeconds) {
            throw new \InvalidArgumentException('At least one target is required');
        }
        if (($this->distance?->toFloat() ?? 1) <= 0 || ($this->elevation?->toFloat() ?? 1) <= 0 || ($this->movingTimeInSeconds ?? 1) <= 0) {
            throw new \InvalidArgumentException('Targets must be greater than zero');
        }
        if ($this->toleranceInPercent < self::MIN_TOLERANCE_IN_PERCENT || $this->toleranceInPercent > self::MAX_TOLERANCE_IN_PERCENT) {
            throw new \InvalidArgumentException(sprintf('Tolerance must be between %d and %d', self::MIN_TOLERANCE_IN_PERCENT, self::MAX_TOLERANCE_IN_PERCENT));
        }
    }

    /**
     * @throws \InvalidArgumentException
     */
    public static function create(
        ActivityType $activityType,
        ?Kilometer $distance,
        ?Meter $elevation,
        ?int $movingTimeInSeconds,
        int $toleranceInPercent = self::DEFAULT_TOLERANCE_IN_PERCENT,
    ): self {
        return new self(
            activityType: $activityType,
            distance: $distance,
            elevation: $elevation,
            movingTimeInSeconds: $movingTimeInSeconds,
            toleranceInPercent: $toleranceInPercent,
        );
    }

    /**
     * @param array<mixed> $state
     *
     * @throws \InvalidArgumentException
     */
    public static function fromArray(array $state): self
    {
        $activityType = ActivityType::tryFrom(is_string($state['activityType'] ?? null) ? $state['activityType'] : '')
            ?? throw new \InvalidArgumentException('Invalid activity type');

        return new self(
            activityType: $activityType,
            distance: is_numeric($state['distanceInMeter'] ?? null) ? Meter::from((float) $state['distanceInMeter'])->toKilometer() : null,
            elevation: is_numeric($state['elevationInMeter'] ?? null) ? Meter::from((float) $state['elevationInMeter']) : null,
            movingTimeInSeconds: is_numeric($state['movingTimeInSeconds'] ?? null) ? (int) $state['movingTimeInSeconds'] : null,
            toleranceInPercent: is_numeric($state['toleranceInPercent'] ?? null) ? (int) $state['toleranceInPercent'] : self::DEFAULT_TOLERANCE_IN_PERCENT,
        );
    }

    public function getActivityType(): ActivityType
    {
        return $this->activityType;
    }

    public function getDistance(): ?Kilometer
    {
        return $this->distance;
    }

    public function getElevation(): ?Meter
    {
        return $this->elevation;
    }

    public function getMovingTimeInSeconds(): ?int
    {
        return $this->movingTimeInSeconds;
    }

    public function getToleranceInPercent(): int
    {
        return $this->toleranceInPercent;
    }

    /**
     * Average relative deviation from the targets, or null when the candidate misses
     * at least one of them by more than the tolerance.
     */
    public function deviationFor(RouteCandidate $candidate): ?float
    {
        $targetsAndActuals = [
            [$this->distance?->toMeter()->toFloat(), $candidate->getDistance()->toMeter()->toFloat()],
            [$this->elevation?->toFloat(), $candidate->getElevation()->toFloat()],
            [$this->movingTimeInSeconds, $candidate->getMovingTimeInSeconds()],
        ];

        $tolerance = $this->toleranceInPercent / 100;
        $deviations = [];
        foreach ($targetsAndActuals as [$target, $actual]) {
            if (null === $target) {
                continue;
            }
            $deviation = abs($actual - $target) / $target;
            if ($deviation > $tolerance) {
                return null;
            }
            $deviations[] = $deviation;
        }

        return array_sum($deviations) / count($deviations);
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return [
            'activityType' => $this->activityType->value,
            'distanceInMeter' => $this->distance?->toMeter()->toInt(),
            'elevationInMeter' => $this->elevation?->toInt(),
            'movingTimeInSeconds' => $this->movingTimeInSeconds,
            'toleranceInPercent' => $this->toleranceInPercent,
        ];
    }
}
