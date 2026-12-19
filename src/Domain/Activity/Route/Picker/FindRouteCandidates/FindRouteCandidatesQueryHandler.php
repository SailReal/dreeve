<?php

declare(strict_types=1);

namespace App\Domain\Activity\Route\Picker\FindRouteCandidates;

use App\Domain\Activity\ActivityId;
use App\Domain\Activity\Route\Match\RouteFingerprint;
use App\Domain\Activity\Route\Picker\RouteCandidate;
use App\Domain\Activity\Route\Picker\RouteCandidates;
use App\Domain\Activity\Route\RouteGeography;
use App\Domain\Activity\SportType\SportType;
use App\Domain\Activity\WorldType;
use App\Infrastructure\CQRS\Query\Query;
use App\Infrastructure\CQRS\Query\QueryHandler;
use App\Infrastructure\CQRS\Query\Response;
use App\Infrastructure\Measurement\Length\Meter;
use App\Infrastructure\Serialization\Json;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;
use Doctrine\DBAL\Connection;

final readonly class FindRouteCandidatesQueryHandler implements QueryHandler
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    /**
     * @param Query<Response> $query
     */
    public function handle(Query $query): Response
    {
        assert($query instanceof FindRouteCandidates);

        $activities = $this->connection->executeQuery(
            <<<SQL
                SELECT Activity.activityId,
                       Activity.name,
                       Activity.sportType,
                       Activity.distance,
                       Activity.elevation,
                       Activity.movingTimeInSeconds,
                       Activity.startDateTime,
                       Activity.routeGeography,
                       ActivityRouteSignature.cellCount,
                       ActivityRouteSignature.cells,
                       ActivityRouteSignature.waypoints
                FROM Activity
                LEFT JOIN ActivityRouteSignature ON ActivityRouteSignature.activityId = Activity.activityId
                WHERE Activity.activityType = :activityType
                  AND Activity.worldType = :worldType
                  AND Activity.polyline IS NOT NULL AND Activity.polyline <> ''
                ORDER BY Activity.startDateTime ASC,
                         Activity.activityId ASC
            SQL,
            [
                'activityType' => $query->getActivityType()->value,
                'worldType' => WorldType::REAL_WORLD->value,
            ]
        )->fetchAllAssociative();

        // Oldest first, so every group is keyed by the first time the route was ridden.
        // Each activity joins the first group whose first activity it matches.
        /** @var list<array{fingerprint: RouteFingerprint|null, activities: non-empty-list<array<string, mixed>>}> $groups */
        $groups = [];
        foreach ($activities as $activity) {
            $fingerprint = null === $activity['cellCount'] ? null : RouteFingerprint::fromCompressed(
                cellCount: (int) $activity['cellCount'],
                compressedCells: (string) $activity['cells'],
                compressedWaypoints: (string) $activity['waypoints'],
                distanceInMeter: (int) $activity['distance'],
            );
            if ($fingerprint instanceof RouteFingerprint && !$fingerprint->hasEnoughCells()) {
                // Too short to compare reliably, so it's a route of its own.
                $fingerprint = null;
            }

            if ($fingerprint instanceof RouteFingerprint) {
                foreach ($groups as $index => $group) {
                    if (null === $group['fingerprint']
                        || !$group['fingerprint']->isComparableTo($fingerprint)
                        || !$group['fingerprint']->matches($fingerprint)) {
                        continue;
                    }
                    $groups[$index]['activities'][] = $activity;
                    continue 2;
                }
            }

            $groups[] = [
                'fingerprint' => $fingerprint,
                'activities' => [$activity],
            ];
        }

        return new FindRouteCandidatesResponse(RouteCandidates::fromArray(array_map(
            $this->buildRouteCandidate(...),
            array_column($groups, 'activities'),
        )));
    }

    /**
     * @param non-empty-list<array<string, mixed>> $activities oldest first
     */
    private function buildRouteCandidate(array $activities): RouteCandidate
    {
        $oldest = $activities[0];
        $mostRecent = $activities[count($activities) - 1];

        $routeGeography = Json::decode((string) ($mostRecent['routeGeography'] ?? '') ?: '[]');

        return RouteCandidate::fromState(
            key: ActivityId::fromString((string) $oldest['activityId']),
            mostRecentActivityId: ActivityId::fromString((string) $mostRecent['activityId']),
            name: (string) $mostRecent['name'],
            sportType: SportType::from((string) $mostRecent['sportType']),
            distance: Meter::from($this->median(array_column($activities, 'distance')))->toKilometer(),
            elevation: Meter::from($this->median(array_column($activities, 'elevation'))),
            movingTimeInSeconds: (int) round($this->median(array_column($activities, 'movingTimeInSeconds'))),
            numberOfActivities: count($activities),
            lastActivityOn: SerializableDateTime::fromString((string) $mostRecent['startDateTime']),
            routeGeography: RouteGeography::create(is_array($routeGeography) ? $routeGeography : []),
        );
    }

    /**
     * @param array<mixed> $values
     */
    private function median(array $values): float
    {
        $numbers = array_map(floatval(...), $values);
        sort($numbers);
        $count = count($numbers);
        if (0 === $count) {
            return 0.0;
        }

        $middle = intdiv($count, 2);

        return 0 === $count % 2
            ? ($numbers[$middle - 1] + $numbers[$middle]) / 2
            : $numbers[$middle];
    }
}
