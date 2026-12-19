<?php

declare(strict_types=1);

namespace App\Domain\Activity\Route\Picker\SaveRoutePickerCriteria;

use App\Domain\Activity\Route\Picker\RoutePickerCriteria;
use App\Domain\Activity\Route\Picker\RoutePickerSessionRepository;
use App\Domain\Settings\SettingsRepository;
use App\Infrastructure\CQRS\Command\Command;
use App\Infrastructure\CQRS\Command\CommandHandler;

final readonly class SaveRoutePickerCriteriaCommandHandler implements CommandHandler
{
    public function __construct(
        private RoutePickerSessionRepository $routePickerSessionRepository,
        private SettingsRepository $settingsRepository,
    ) {
    }

    public function handle(Command $command): void
    {
        assert($command instanceof SaveRoutePickerCriteria);

        $unitSystem = $this->settingsRepository->appearance()->getUnitSystem();
        $distance = $command->getDistance();
        $elevation = $command->getElevation();

        $criteria = RoutePickerCriteria::create(
            activityType: $command->getActivityType(),
            distance: null === $distance ? null : $unitSystem->distance($distance)->toMeter()->toKilometer(),
            elevation: null === $elevation ? null : $unitSystem->elevation($elevation)->toMeter(),
            movingTimeInSeconds: $command->getMovingTimeInSeconds(),
            toleranceInPercent: $command->getToleranceInPercent(),
        );

        // A new search starts from scratch: every matching route is back in the deck.
        $this->routePickerSessionRepository->save(
            $this->routePickerSessionRepository->find($command->getDay())->withoutDecisions()->withCriteria($criteria),
        );
    }
}
