<?php

declare(strict_types=1);

namespace App\Tests\Domain\Activity\Route\Picker\ResetRoutePicker;

use App\Domain\Activity\ActivityId;
use App\Domain\Activity\ActivityType;
use App\Domain\Activity\Route\Picker\ResetRoutePicker\ResetRoutePicker;
use App\Domain\Activity\Route\Picker\RoutePickerCriteria;
use App\Domain\Activity\Route\Picker\RoutePickerDecision;
use App\Domain\Activity\Route\Picker\RoutePickerSession;
use App\Domain\Activity\Route\Picker\RoutePickerSessionRepository;
use App\Infrastructure\CQRS\Command\Bus\CommandBus;
use App\Infrastructure\CQRS\Command\Deserialize\CouldNotDeserializeCommand;
use App\Infrastructure\Serialization\Input;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;
use App\Tests\ContainerTestCase;

class ResetRoutePickerCommandHandlerTest extends ContainerTestCase
{
    public function testHandle(): void
    {
        $repository = $this->getContainer()->get(RoutePickerSessionRepository::class);
        $criteria = RoutePickerCriteria::create(
            activityType: ActivityType::RIDE,
            distance: null,
            elevation: null,
            movingTimeInSeconds: 3600,
        );
        $repository->save(RoutePickerSession::empty(SerializableDateTime::fromString('2023-10-18'))
            ->withCriteria($criteria)
            ->decide(ActivityId::fromUnprefixed('1'), RoutePickerDecision::LIKE));

        $this->getContainer()->get(CommandBus::class)->dispatch(ResetRoutePicker::fromPayload(Input::from(['day' => '2023-10-18'])));

        $session = $repository->find(SerializableDateTime::fromString('2023-10-18'));
        $this->assertSame([], $session->getDecisions());
        $this->assertEquals($criteria, $session->getCriteria());
    }

    public function testFromPayloadThrowsOnInvalidDay(): void
    {
        $this->expectExceptionObject(CouldNotDeserializeCommand::invalidPayload('The "day" must be a date formatted as YYYY-MM-DD.'));

        ResetRoutePicker::fromPayload(Input::from(['day' => '2023-13-45']));
    }
}
