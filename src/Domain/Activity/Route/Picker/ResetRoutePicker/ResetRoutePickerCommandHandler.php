<?php

declare(strict_types=1);

namespace App\Domain\Activity\Route\Picker\ResetRoutePicker;

use App\Domain\Activity\Route\Picker\RoutePickerSessionRepository;
use App\Infrastructure\CQRS\Command\Command;
use App\Infrastructure\CQRS\Command\CommandHandler;

final readonly class ResetRoutePickerCommandHandler implements CommandHandler
{
    public function __construct(
        private RoutePickerSessionRepository $routePickerSessionRepository,
    ) {
    }

    public function handle(Command $command): void
    {
        assert($command instanceof ResetRoutePicker);

        $this->routePickerSessionRepository->save(
            $this->routePickerSessionRepository->find($command->getDay())->withoutDecisions(),
        );
    }
}
