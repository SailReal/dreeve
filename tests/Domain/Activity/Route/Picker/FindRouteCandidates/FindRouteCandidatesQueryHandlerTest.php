<?php

declare(strict_types=1);

namespace App\Tests\Domain\Activity\Route\Picker\FindRouteCandidates;

use App\Domain\Activity\ActivityId;
use App\Domain\Activity\ActivityRepository;
use App\Domain\Activity\ActivityType;
use App\Domain\Activity\ActivityWithRawData;
use App\Domain\Activity\Route\Picker\FindRouteCandidates\FindRouteCandidates;
use App\Domain\Activity\Route\Picker\RouteCandidate;
use App\Domain\Activity\Route\RouteGeography;
use App\Domain\Activity\Route\Signature\ActivityRouteSignatureRepository;
use App\Domain\Activity\SportType\SportType;
use App\Domain\Activity\WorldType;
use App\Domain\Geography\Grid\RouteCells;
use App\Infrastructure\CQRS\Query\Bus\QueryBus;
use App\Infrastructure\Measurement\Length\Kilometer;
use App\Infrastructure\Measurement\Length\Meter;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;
use App\Tests\ContainerTestCase;
use App\Tests\Domain\Activity\ActivityBuilder;
use App\Tests\Domain\Activity\Route\Signature\ActivityRouteSignatureBuilder;

class FindRouteCandidatesQueryHandlerTest extends ContainerTestCase
{
    private const string POLYLINE = '_p~iF~ps|U_ulLnnqC_mqNvxq`@';

    private QueryBus $queryBus;

    public function testHandle(): void
    {
        $route = range(1, 20);

        $this->addActivity('loop-2', $route, startDateTime: '2023-06-01', distance: 10.5, elevation: 120, movingTimeInSeconds: 3000, sportType: SportType::GRAVEL_RIDE);
        $this->addActivity('loop-1', $route, startDateTime: '2023-01-01', distance: 10, elevation: 100, movingTimeInSeconds: 3600, city: 'Bruges');
        $this->addActivity('loop-3', [...range(1, 16), 901, 902, 903, 904], startDateTime: '2023-09-01', distance: 11, elevation: 140, movingTimeInSeconds: 4200, city: 'Ghent');
        $this->addActivity('other-route', [...range(1, 10), ...range(901, 910)], startDateTime: '2023-02-01');
        $this->addActivity('too-few-cells', range(1, 5), startDateTime: '2023-03-01');
        $this->addActivity('same-cells-too-few', range(1, 5), startDateTime: '2023-03-02');
        $this->addActivity('without-signature', null, startDateTime: '2023-04-01');
        $this->addActivity('without-polyline', $route, startDateTime: '2023-05-01', polyline: null);
        $this->addActivity('run', $route, startDateTime: '2023-05-02', sportType: SportType::RUN);
        $this->addActivity('zwift', $route, startDateTime: '2023-05-03', worldType: WorldType::ZWIFT);

        $candidates = $this->queryBus->ask(new FindRouteCandidates(ActivityType::RIDE))->getRouteCandidates();

        $this->assertEquals(
            [
                ['activity-loop-1', 'activity-loop-3', 'loop-3', SportType::RIDE, 10.5, 120.0, 3600, 3, '2023-09-01', 'Ghent'],
                ['activity-other-route', 'activity-other-route', 'other-route', SportType::RIDE, 10.0, 0.0, 3600, 1, '2023-02-01', null],
                ['activity-too-few-cells', 'activity-too-few-cells', 'too-few-cells', SportType::RIDE, 10.0, 0.0, 3600, 1, '2023-03-01', null],
                ['activity-same-cells-too-few', 'activity-same-cells-too-few', 'same-cells-too-few', SportType::RIDE, 10.0, 0.0, 3600, 1, '2023-03-02', null],
                ['activity-without-signature', 'activity-without-signature', 'without-signature', SportType::RIDE, 10.0, 0.0, 3600, 1, '2023-04-01', null],
            ],
            $candidates->map(static fn (RouteCandidate $candidate): array => [
                (string) $candidate->getKey(),
                (string) $candidate->getMostRecentActivityId(),
                $candidate->getName(),
                $candidate->getSportType(),
                $candidate->getDistance()->toFloat(),
                $candidate->getElevation()->toFloat(),
                $candidate->getMovingTimeInSeconds(),
                $candidate->getNumberOfActivities(),
                $candidate->getLastActivityOn()->format('Y-m-d'),
                $candidate->getStartingPoint(),
            ]),
        );
    }

    public function testHandleWithoutActivities(): void
    {
        $this->assertTrue($this->queryBus->ask(new FindRouteCandidates(ActivityType::RIDE))->getRouteCandidates()->isEmpty());
    }

    /**
     * @param list<int>|null $cells
     */
    private function addActivity(
        string $activityId,
        ?array $cells,
        string $startDateTime,
        float $distance = 10,
        int $elevation = 0,
        int $movingTimeInSeconds = 3600,
        SportType $sportType = SportType::RIDE,
        WorldType $worldType = WorldType::REAL_WORLD,
        ?string $polyline = self::POLYLINE,
        ?string $city = null,
    ): void {
        $this->getContainer()->get(ActivityRepository::class)->add(ActivityWithRawData::fromState(
            ActivityBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed($activityId))
                ->withName($activityId)
                ->withStartDateTime(SerializableDateTime::fromString($startDateTime.' 10:00:00'))
                ->withDistance(Kilometer::from($distance))
                ->withElevation(Meter::from($elevation))
                ->withMovingTimeInSeconds($movingTimeInSeconds)
                ->withSportType($sportType)
                ->withWorldType($worldType)
                ->withPolyline($polyline)
                ->withRouteGeography(RouteGeography::create(null === $city ? [] : ['country_code' => 'BE', 'city' => $city]))
                ->build(),
            []
        ));

        if (null === $cells) {
            return;
        }

        $this->getContainer()->get(ActivityRouteSignatureRepository::class)->add(
            ActivityRouteSignatureBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed($activityId))
                ->withCells(RouteCells::fromArray($cells))
                ->build()
        );
    }

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->queryBus = $this->getContainer()->get(QueryBus::class);
    }
}
