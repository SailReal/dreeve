<?php

declare(strict_types=1);

namespace App\Tests\Domain\Activity\Route\Picker\UndoRouteCandidateSwipe;

use App\Domain\Activity\ActivityId;
use App\Domain\Activity\Route\Picker\RoutePickerDecision;
use App\Domain\Activity\Route\Picker\RoutePickerSession;
use App\Domain\Activity\Route\Picker\RoutePickerSessionRepository;
use App\Domain\Activity\Route\Picker\UndoRouteCandidateSwipe\UndoRouteCandidateSwipe;
use App\Infrastructure\CQRS\Command\Bus\CommandBus;
use App\Infrastructure\CQRS\Command\Deserialize\CouldNotDeserializeCommand;
use App\Infrastructure\Serialization\Input;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;
use App\Tests\ContainerTestCase;

class UndoRouteCandidateSwipeCommandHandlerTest extends ContainerTestCase
{
    public function testHandle(): void
    {
        $repository = $this->getContainer()->get(RoutePickerSessionRepository::class);
        $repository->save(RoutePickerSession::empty(SerializableDateTime::fromString('2023-10-18'))
            ->decide(ActivityId::fromUnprefixed('1'), RoutePickerDecision::LIKE)
            ->decide(ActivityId::fromUnprefixed('2'), RoutePickerDecision::LIKE)
            ->decide(ActivityId::fromUnprefixed('1'), RoutePickerDecision::LIKE)
            ->decide(ActivityId::fromUnprefixed('2'), RoutePickerDecision::NOPE));

        $commandBus = $this->getContainer()->get(CommandBus::class);
        $commandBus->dispatch(UndoRouteCandidateSwipe::fromPayload(Input::from(['day' => '2023-10-18'])));
        $commandBus->dispatch(UndoRouteCandidateSwipe::fromPayload(Input::from(['day' => '2023-10-18'])));

        $session = $repository->find(SerializableDateTime::fromString('2023-10-18'));
        $this->assertEquals(
            ['activity-1' => RoutePickerDecision::LIKE, 'activity-2' => RoutePickerDecision::LIKE],
            $session->getDecisions(),
        );
        $this->assertEquals(['activity-1' => 1, 'activity-2' => 1], $session->getLikeRounds());
        $this->assertCount(2, $session->getHistory());
    }

    public function testFromPayloadThrowsOnInvalidDay(): void
    {
        $this->expectExceptionObject(CouldNotDeserializeCommand::invalidPayload('The "day" must be a date formatted as YYYY-MM-DD.'));

        UndoRouteCandidateSwipe::fromPayload(Input::from([]));
    }
}
