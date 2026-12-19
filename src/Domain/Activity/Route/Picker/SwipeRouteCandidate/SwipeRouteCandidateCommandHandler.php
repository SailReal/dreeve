<?php

declare(strict_types=1);

namespace App\Domain\Activity\Route\Picker\SwipeRouteCandidate;

use App\Domain\Activity\Route\Picker\RoutePickerSessionRepository;
use App\Infrastructure\CQRS\Command\Command;
use App\Infrastructure\CQRS\Command\CommandHandler;

final readonly class SwipeRouteCandidateCommandHandler implements CommandHandler
{
    public function __construct(
        private RoutePickerSessionRepository $routePickerSessionRepository,
    ) {
    }

    public function handle(Command $command): void
    {
        assert($command instanceof SwipeRouteCandidate);

        $this->routePickerSessionRepository->save(
            $this->routePickerSessionRepository->find($command->getDay())->decide(
                candidateKey: $command->getCandidateKey(),
                decision: $command->getDecision(),
            ),
        );
    }
}
