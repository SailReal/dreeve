<?php

declare(strict_types=1);

namespace App\Domain\Activity\Route\Picker\SaveRoutePickerCriteria;

use App\Domain\Activity\ActivityType;
use App\Domain\Activity\Route\Picker\RoutePickerCriteria;
use App\Domain\Activity\Route\Picker\RoutePickerSession;
use App\Infrastructure\CQRS\Command\Deserialize\CouldNotDeserializeCommand;
use App\Infrastructure\CQRS\Command\Deserialize\DeserializableCommand;
use App\Infrastructure\CQRS\Command\Deserialize\ProvidesCommandName;
use App\Infrastructure\CQRS\Command\DomainCommand;
use App\Infrastructure\CQRS\Command\SuppressesFlashMessage;
use App\Infrastructure\Serialization\Input;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;

#[SuppressesFlashMessage]
final readonly class SaveRoutePickerCriteria extends DomainCommand implements DeserializableCommand
{
    use ProvidesCommandName;

    /**
     * Distance and elevation are expressed in the configured unit system.
     */
    private function __construct(
        private SerializableDateTime $day,
        private ActivityType $activityType,
        private ?float $distance,
        private ?float $elevation,
        private ?int $movingTimeInSeconds,
        private int $toleranceInPercent,
    ) {
    }

    public static function fromPayload(Input $input): self
    {
        try {
            $day = RoutePickerSession::parseDay($input->string('day') ?? '');
        } catch (\InvalidArgumentException) {
            throw CouldNotDeserializeCommand::invalidPayload('The "day" must be a date formatted as YYYY-MM-DD.');
        }

        $activityType = ActivityType::tryFrom($input->string('activityType') ?? '')
            ?? throw CouldNotDeserializeCommand::invalidPayload('The "activityType" is invalid.');

        $distance = self::positiveNumberOrNull($input, 'distance');
        $elevation = self::positiveNumberOrNull($input, 'elevation');

        $movingTimeInSeconds = null;
        $movingTime = $input->input('movingTime');
        if ($movingTime instanceof Input) {
            $hours = $movingTime->has('hours') ? $movingTime->int('hours') : 0;
            $minutes = $movingTime->has('minutes') ? $movingTime->int('minutes') : 0;
            if (null === $hours || null === $minutes || $hours < 0 || $minutes < 0 || $minutes > 59) {
                throw CouldNotDeserializeCommand::invalidPayload('The "movingTime" must consist of whole hours and minutes.');
            }
            $movingTimeInSeconds = ($hours * 60 + $minutes) * 60 ?: null;
        }

        if (null === $distance && null === $elevation && null === $movingTimeInSeconds) {
            throw CouldNotDeserializeCommand::invalidPayload('Set at least one of distance, elevation or moving time.');
        }

        $toleranceInPercent = $input->has('tolerance') ? $input->int('tolerance') : RoutePickerCriteria::DEFAULT_TOLERANCE_IN_PERCENT;
        if (null === $toleranceInPercent
            || $toleranceInPercent < RoutePickerCriteria::MIN_TOLERANCE_IN_PERCENT
            || $toleranceInPercent > RoutePickerCriteria::MAX_TOLERANCE_IN_PERCENT) {
            throw CouldNotDeserializeCommand::invalidPayload(sprintf('The "tolerance" must be a whole number between %d and %d.', RoutePickerCriteria::MIN_TOLERANCE_IN_PERCENT, RoutePickerCriteria::MAX_TOLERANCE_IN_PERCENT));
        }

        return new self(
            day: $day,
            activityType: $activityType,
            distance: $distance,
            elevation: $elevation,
            movingTimeInSeconds: $movingTimeInSeconds,
            toleranceInPercent: $toleranceInPercent,
        );
    }

    private static function positiveNumberOrNull(Input $input, string $key): ?float
    {
        if (!$input->has($key)) {
            return null;
        }

        $value = $input->float($key);
        if (null === $value || $value <= 0) {
            throw CouldNotDeserializeCommand::invalidPayload(sprintf('The "%s" must be a positive number.', $key));
        }

        return $value;
    }

    public function getDay(): SerializableDateTime
    {
        return $this->day;
    }

    public function getActivityType(): ActivityType
    {
        return $this->activityType;
    }

    public function getDistance(): ?float
    {
        return $this->distance;
    }

    public function getElevation(): ?float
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
}
