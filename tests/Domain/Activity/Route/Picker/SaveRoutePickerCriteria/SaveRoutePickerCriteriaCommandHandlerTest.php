<?php

declare(strict_types=1);

namespace App\Tests\Domain\Activity\Route\Picker\SaveRoutePickerCriteria;

use App\Domain\Activity\ActivityId;
use App\Domain\Activity\ActivityType;
use App\Domain\Activity\Route\Picker\RoutePickerCriteria;
use App\Domain\Activity\Route\Picker\RoutePickerDecision;
use App\Domain\Activity\Route\Picker\RoutePickerSession;
use App\Domain\Activity\Route\Picker\RoutePickerSessionRepository;
use App\Domain\Activity\Route\Picker\SaveRoutePickerCriteria\SaveRoutePickerCriteria;
use App\Infrastructure\CQRS\Command\Bus\CommandBus;
use App\Infrastructure\CQRS\Command\Deserialize\CouldNotDeserializeCommand;
use App\Infrastructure\Measurement\Length\Kilometer;
use App\Infrastructure\Measurement\Length\Meter;
use App\Infrastructure\Serialization\Input;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;
use App\Tests\ContainerTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class SaveRoutePickerCriteriaCommandHandlerTest extends ContainerTestCase
{
    public function testHandle(): void
    {
        $repository = $this->getContainer()->get(RoutePickerSessionRepository::class);
        $repository->save(RoutePickerSession::empty(SerializableDateTime::fromString('2023-10-18'))
            ->decide(ActivityId::fromUnprefixed('1'), RoutePickerDecision::NOPE));

        $this->getContainer()->get(CommandBus::class)->dispatch(SaveRoutePickerCriteria::fromPayload(Input::from([
            'day' => '2023-10-18',
            'activityType' => 'Ride',
            'distance' => '62.5',
            'elevation' => '750',
            'movingTime' => ['hours' => '2', 'minutes' => '30'],
            'tolerance' => '15',
        ])));

        $session = $repository->find(SerializableDateTime::fromString('2023-10-18'));
        $this->assertEquals(
            RoutePickerCriteria::create(
                activityType: ActivityType::RIDE,
                distance: Kilometer::from(62.5),
                elevation: Meter::from(750),
                movingTimeInSeconds: 9000,
                toleranceInPercent: 15,
            ),
            $session->getCriteria(),
        );
        $this->assertSame([], $session->getDecisions(), 'A new search starts from scratch');
        $this->assertFalse($session->canUndo());
    }

    public function testHandleWithOnlyAMovingTime(): void
    {
        $this->getContainer()->get(CommandBus::class)->dispatch(SaveRoutePickerCriteria::fromPayload(Input::from([
            'day' => '2023-10-18',
            'activityType' => 'Run',
            'distance' => '',
            'elevation' => '',
            'movingTime' => ['hours' => '', 'minutes' => '45'],
        ])));

        $this->assertEquals(
            RoutePickerCriteria::create(
                activityType: ActivityType::RUN,
                distance: null,
                elevation: null,
                movingTimeInSeconds: 2700,
            ),
            $this->getContainer()->get(RoutePickerSessionRepository::class)->find(SerializableDateTime::fromString('2023-10-18'))->getCriteria(),
        );
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('provideInvalidPayloads')]
    public function testFromPayloadThrowsOnInvalidPayload(array $payload, string $expectedExceptionMessage): void
    {
        $this->expectExceptionObject(CouldNotDeserializeCommand::invalidPayload($expectedExceptionMessage));

        SaveRoutePickerCriteria::fromPayload(Input::from($payload));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function provideInvalidPayloads(): iterable
    {
        $valid = ['day' => '2023-10-18', 'activityType' => 'Ride', 'distance' => '50'];

        yield 'missing day' => [[...$valid, 'day' => ''], 'The "day" must be a date formatted as YYYY-MM-DD.'];
        yield 'invalid day' => [[...$valid, 'day' => '18-10-2023'], 'The "day" must be a date formatted as YYYY-MM-DD.'];
        yield 'invalid activity type' => [[...$valid, 'activityType' => 'Swim'], 'The "activityType" is invalid.'];
        yield 'negative distance' => [[...$valid, 'distance' => '-5'], 'The "distance" must be a positive number.'];
        yield 'invalid elevation' => [[...$valid, 'elevation' => 'lots'], 'The "elevation" must be a positive number.'];
        yield 'invalid minutes' => [[...$valid, 'movingTime' => ['hours' => '1', 'minutes' => '75']], 'The "movingTime" must consist of whole hours and minutes.'];
        yield 'fractional hours' => [[...$valid, 'movingTime' => ['hours' => '1.5']], 'The "movingTime" must consist of whole hours and minutes.'];
        yield 'no targets' => [[...$valid, 'distance' => '', 'movingTime' => ['hours' => '0', 'minutes' => '0']], 'Set at least one of distance, elevation or moving time.'];
        yield 'tolerance too high' => [[...$valid, 'tolerance' => '150'], 'The "tolerance" must be a whole number between 1 and 100.'];
        yield 'tolerance not a number' => [[...$valid, 'tolerance' => 'a bit'], 'The "tolerance" must be a whole number between 1 and 100.'];
    }
}
