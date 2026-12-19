<?php

declare(strict_types=1);

namespace App\Tests\Domain\Activity\Route\Picker;

use App\Domain\Activity\ActivityId;
use App\Domain\Activity\ActivityType;
use App\Domain\Activity\Route\Picker\RoutePickerCriteria;
use App\Domain\Activity\Route\Picker\RoutePickerDecision;
use App\Domain\Activity\Route\Picker\RoutePickerSession;
use App\Domain\Activity\Route\Picker\RoutePickerSessionRepository;
use App\Infrastructure\KeyValue\Key;
use App\Infrastructure\KeyValue\KeyValue;
use App\Infrastructure\KeyValue\KeyValueStore;
use App\Infrastructure\KeyValue\Value;
use App\Infrastructure\Measurement\Length\Kilometer;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;
use App\Tests\ContainerTestCase;

class KeyValueBasedRoutePickerSessionRepositoryTest extends ContainerTestCase
{
    private RoutePickerSessionRepository $routePickerSessionRepository;

    public function testFindWhenNothingWasSaved(): void
    {
        $session = $this->routePickerSessionRepository->find(SerializableDateTime::fromString('2023-10-18'));

        $this->assertEquals(RoutePickerSession::empty(SerializableDateTime::fromString('2023-10-18')), $session);
        $this->assertNull($this->routePickerSessionRepository->findMostRecentCriteria());
    }

    public function testSaveAndFind(): void
    {
        $criteria = RoutePickerCriteria::create(
            activityType: ActivityType::RIDE,
            distance: Kilometer::from(50),
            elevation: null,
            movingTimeInSeconds: 7200,
        );
        $session = RoutePickerSession::empty(SerializableDateTime::fromString('2023-10-18'))
            ->withCriteria($criteria)
            ->decide(ActivityId::fromUnprefixed('1'), RoutePickerDecision::NOPE)
            ->decide(ActivityId::fromUnprefixed('2'), RoutePickerDecision::LIKE)
            ->decide(ActivityId::fromUnprefixed('3'), RoutePickerDecision::SUPER_LIKE);

        $this->routePickerSessionRepository->save($session);

        $this->assertEquals($session, $this->routePickerSessionRepository->find(SerializableDateTime::fromString('2023-10-18 20:00:00')));
        $this->assertEquals(
            RoutePickerSession::empty(SerializableDateTime::fromString('2023-10-19')),
            $this->routePickerSessionRepository->find(SerializableDateTime::fromString('2023-10-19')),
        );
        $this->assertEquals($criteria, $this->routePickerSessionRepository->findMostRecentCriteria());
    }

    public function testSaveForgetsDaysThatHavePassed(): void
    {
        // The test clock is set to 2023-10-17.
        $criteria = RoutePickerCriteria::create(
            activityType: ActivityType::RIDE,
            distance: Kilometer::from(50),
            elevation: null,
            movingTimeInSeconds: null,
        );
        foreach (['2023-10-16', '2023-10-17'] as $day) {
            $this->routePickerSessionRepository->save(
                RoutePickerSession::empty(SerializableDateTime::fromString($day))
                    ->withCriteria($criteria)
                    ->decide(ActivityId::fromUnprefixed('1'), RoutePickerDecision::LIKE)
            );
        }
        $this->routePickerSessionRepository->save(RoutePickerSession::empty(SerializableDateTime::fromString('2023-10-20')));

        $this->assertNull($this->routePickerSessionRepository->find(SerializableDateTime::fromString('2023-10-16'))->getCriteria());
        $this->assertEquals($criteria, $this->routePickerSessionRepository->find(SerializableDateTime::fromString('2023-10-17'))->getCriteria());
        $this->assertEquals($criteria, $this->routePickerSessionRepository->findMostRecentCriteria(), 'A session without criteria keeps the last ones');
    }

    public function testFindIgnoresInvalidState(): void
    {
        $this->getContainer()->get(KeyValueStore::class)->save(KeyValue::fromState(
            key: Key::ROUTE_PICKER,
            value: Value::fromString('{"sessions":{"2023-10-18":{"criteria":{"activityType":"Ride"},"decisions":{"activity-1":"like","activity-2":"maybe","invalid":"nope"}}},"lastCriteria":"invalid"}'),
        ));

        $session = $this->routePickerSessionRepository->find(SerializableDateTime::fromString('2023-10-18'));

        $this->assertNull($session->getCriteria());
        $this->assertSame(['activity-1' => RoutePickerDecision::LIKE], $session->getDecisions());
        $this->assertNull($this->routePickerSessionRepository->findMostRecentCriteria());
    }

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->routePickerSessionRepository = $this->getContainer()->get(RoutePickerSessionRepository::class);
    }
}
